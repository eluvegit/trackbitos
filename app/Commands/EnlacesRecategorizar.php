<?php

namespace App\Commands;

use App\Services\EnlacesCategoriasGuia;
use App\Services\EnlacesPropuestas;
use App\Services\RedEnlacesIA;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Repasa con la IA los enlaces de una categoría (por defecto «Conocimiento»)
 * y propone qué categorías les tocan según la guía de categorías: tus
 * descripciones de Enlaces › Categorías y ejemplos que tú ya categorizaste.
 *
 * Un enlace puede tener varias categorías: la IA puede proponer MOVERLO (deja
 * de estar en la de origen) o AÑADIRLE otra (sigue también en la de origen).
 * Las categorías que ya tenía no se tocan.
 *
 * Sin --aplicar solo enseña la lista y la guarda en writable/; con --aplicar
 * aplica exactamente esa lista (sin volver a preguntar a la IA).
 */
class EnlacesRecategorizar extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'enlaces:recategorizar';
    protected $description = 'Propone con la IA qué categorías tocan a los enlaces de una categoría (mover o añadir) y, con --aplicar, lo hace.';
    protected $usage       = 'enlaces:recategorizar [--de conocimiento] [--aplicar [--sin 12,34]]';
    protected $options     = [
        '--de'      => 'Slug de la categoría que se repasa (por defecto: conocimiento).',
        '--aplicar' => 'Aplica la lista guardada en la última revisión.',
        '--sin'     => 'Con --aplicar: ids (separados por comas) que se quedan como están.',
    ];

    private const TANDA   = 30;
    private const FICHERO = WRITEPATH . 'enlaces_recategorizar.json';

    public function run(array $params)
    {
        return CLI::getOption('aplicar') !== null ? $this->aplicar() : $this->revisar();
    }

    private function revisar(): int
    {
        if (! EnlacesPropuestas::hayIA()) {
            CLI::error('Falta la clave de la IA en el .env (braintogram.anthropicApiKey).');

            return EXIT_ERROR;
        }
        $db   = db_connect();
        $slug = (string) (CLI::getOption('de') ?: 'conocimiento');
        $de   = $db->table('enlaces_categorias')->where('slug', $slug)->get()->getRowArray();
        if (! $de) {
            CLI::error("No hay ninguna categoría con slug «{$slug}».");

            return EXIT_ERROR;
        }
        $de    = ['id' => (int) $de['id'], 'nombre' => $de['nombre']];
        $cats  = array_column($db->table('enlaces_categorias')->select('id, nombre')->get()->getResultArray(), 'nombre', 'id');
        $items = $db->table('enlaces_items e')->select('e.id, e.titulo, e.url')
            ->join('enlaces_item_categorias c', 'c.item_id = e.id')
            ->where('c.categoria_id', $de['id'])->where('e.archivado_at', null)
            ->orderBy('e.id')->get()->getResultArray();
        CLI::write(count($items) . " enlaces en {$de['nombre']}. Preguntando a la IA…");

        $tags  = [];
        $tiene = []; // categorías que ya tiene cada enlace
        if ($items) {
            $ids = array_column($items, 'id');
            foreach ($db->table('enlaces_item_etiquetas eie')->select('eie.item_id, t.nombre')
                ->join('enlaces_etiquetas t', 't.id = eie.etiqueta_id')
                ->whereIn('eie.item_id', $ids)->get()->getResultArray() as $t) {
                $tags[$t['item_id']][] = $t['nombre'];
            }
            foreach ($db->table('enlaces_item_categorias')->select('item_id, categoria_id')
                ->whereIn('item_id', $ids)->get()->getResultArray() as $c) {
                $tiene[(int) $c['item_id']][] = (int) $c['categoria_id'];
            }
        }

        $cambios = [];
        foreach (array_chunk($items, self::TANDA) as $tanda) {
            $lista = '';
            foreach ($tanda as $it) {
                $otras = array_map(static fn ($c) => $cats[$c] ?? '?', array_diff($tiene[(int) $it['id']] ?? [], [$de['id']]));
                $lista .= "\n#{$it['id']} " . mb_strimwidth(trim((string) $it['titulo']) ?: '(sin título)', 0, 200, '…')
                    . ' | ' . mb_strimwidth((string) $it['url'], 0, 120, '…')
                    . (isset($tags[$it['id']]) ? ' | etiquetas: ' . implode(', ', $tags[$it['id']]) : '')
                    . ($otras ? ' | también en: ' . implode(', ', $otras) : '');
            }
            try {
                $r = RedEnlacesIA::llamar(
                    RedEnlacesIA::MODELO_MAPA,
                    "Estos enlaces están en la categoría «{$de['nombre']}» y la persona sospecha que algunos están mal o les falta alguna. "
                    . EnlacesCategoriasGuia::INSTRUCCION
                    . ' Para cada enlace da en «categorias» la lista COMPLETA de números de categoría que le tocan (1 a ' . EnlacesCategoriasGuia::MAX . ').'
                    . " Incluye «{$de['nombre']}» ({$de['id']}) si le sigue tocando o si dudas; quítala solo si claramente no es suya."
                    . ' Las que figuran en «también en» las puso la persona: inclúyelas.',
                    "GUÍA DE CATEGORÍAS\n" . EnlacesCategoriasGuia::texto(true, array_column($tanda, 'id')) . "\n\nENLACES$lista",
                    ['type' => 'object', 'properties' => ['enlaces' => ['type' => 'array', 'items' => [
                        'type' => 'object', 'additionalProperties' => false, 'required' => ['id', 'categorias'],
                        'properties' => ['id' => ['type' => 'integer'], 'categorias' => ['type' => 'array', 'items' => ['type' => 'integer']]],
                    ]]], 'required' => ['enlaces'], 'additionalProperties' => false],
                    2000 + 60 * count($tanda)
                );
            } catch (\Throwable $e) {
                CLI::error('La IA ha fallado: ' . $e->getMessage());

                return EXIT_ERROR;
            }
            $validos = array_column($tanda, null, 'id');
            foreach ($r['enlaces'] as $e) {
                $id = (int) $e['id'];
                if (! isset($validos[$id])) {
                    continue;
                }
                $propuestas = array_values(array_unique(array_filter(array_map('intval', $e['categorias']), static fn ($c) => isset($cats[$c]))));
                if (! $propuestas) {
                    continue; // sin respuesta útil: se queda como está
                }
                $anadir = array_values(array_diff($propuestas, $tiene[$id] ?? []));
                $quitar = ! in_array($de['id'], $propuestas, true);
                if (! $anadir && ! $quitar) {
                    continue;
                }
                if ($quitar && ! $anadir && count($tiene[$id] ?? []) <= 1) {
                    continue; // se quedaría sin categoría
                }
                $cambios[$id] = ['de' => $de['id'], 'quitar' => $quitar, 'anadir' => array_slice($anadir, 0, EnlacesCategoriasGuia::MAX), 'titulo' => $validos[$id]['titulo']];
            }
            $db->reconnect();
        }

        if (! $cambios) {
            CLI::write('Todos parecen bien como están. No hay nada que cambiar.');
            @unlink(self::FICHERO);

            return EXIT_SUCCESS;
        }

        // Agrupado: «→ Viajes» (mover) y «+ Programación» (añadir, sigue en origen)
        $grupos = [];
        foreach ($cambios as $id => $c) {
            $nombres = implode(' + ', array_map(static fn ($x) => $cats[$x], $c['anadir']));
            $clave   = $c['quitar']
                ? '→ ' . ($nombres !== '' ? $nombres : '(solo quitar ' . $de['nombre'] . ')') . "  (sale de {$de['nombre']})"
                : '+ ' . $nombres . "  (sigue en {$de['nombre']})";
            $grupos[$clave][$id] = $c['titulo'];
        }
        ksort($grupos);
        foreach ($grupos as $clave => $lista) {
            CLI::newLine();
            CLI::write($clave, str_starts_with($clave, '+') ? 'green' : 'cyan');
            foreach ($lista as $id => $t) {
                CLI::write("  #$id  " . (trim((string) $t) ?: '(sin título)'));
            }
        }
        file_put_contents(self::FICHERO, json_encode(array_map(static fn ($c) => ['de' => $c['de'], 'quitar' => $c['quitar'], 'anadir' => $c['anadir']], $cambios)));

        $mueven = count(array_filter($cambios, static fn ($c) => $c['quitar']));
        CLI::newLine();
        CLI::write(count($cambios) . " cambios: $mueven salen de {$de['nombre']} y " . (count($cambios) - $mueven) . ' ganan otra categoría sin salir.', 'yellow');
        CLI::write('Si te parece bien: php spark enlaces:recategorizar --aplicar');
        CLI::write('Para dejar alguno como está: php spark enlaces:recategorizar --aplicar --sin 2989,2651');

        return EXIT_SUCCESS;
    }

    private function aplicar(): int
    {
        $lista = is_file(self::FICHERO) ? json_decode((string) file_get_contents(self::FICHERO), true) : null;
        if (! is_array($lista) || ! $lista || ! array_key_exists('anadir', (array) reset($lista))) {
            CLI::error('No hay lista guardada (o es de una versión anterior): ejecuta antes php spark enlaces:recategorizar (sin --aplicar).');

            return EXIT_ERROR;
        }
        $sin = array_flip(array_map('intval', array_filter(explode(',', (string) CLI::getOption('sin')))));
        $db  = db_connect();
        $t   = $db->table('enlaces_item_categorias');
        $n   = 0;
        foreach ($lista as $id => $c) {
            $id = (int) $id;
            $de = (int) $c['de'];
            if (isset($sin[$id]) || $t->where(['item_id' => $id, 'categoria_id' => $de])->countAllResults() === 0) {
                continue; // excluido, o ya no está en la categoría de origen
            }
            $db->transStart();
            foreach ((array) $c['anadir'] as $a) {
                if ($t->where(['item_id' => $id, 'categoria_id' => (int) $a])->countAllResults() === 0) {
                    $t->insert(['item_id' => $id, 'categoria_id' => (int) $a]);
                }
            }
            if ($c['quitar']) {
                $t->where(['item_id' => $id, 'categoria_id' => $de])->delete();
            }
            $db->transComplete();
            $n++;
        }
        @unlink(self::FICHERO);
        CLI::write("Enlaces cambiados: $n.", 'green');

        return EXIT_SUCCESS;
    }
}
