<?php

namespace App\Services;

/**
 * Lista de la compra desde Braintogram: apuntar lo que falta dictándolo, quitar
 * algo suelto, verla y ponerla a cero. Lo que está en el catálogo se marca como faltante; lo que
 * no, entra como suelto. Si ya había cosas apuntadas se enseñan y se pregunta
 * antes de añadir. Solo cuentan los supermercados visibles, como en la web.
 */
class CompraBot
{
    private const MODELO = 'claude-sonnet-5-6';
    /** Tras apuntar algo, durante este rato lo siguiente entra sin volver a preguntar (acabas de ver la lista). */
    private const SIN_PREGUNTAR = 15 * MINUTE;
    /** Líneas como mucho en un mensaje: Telegram no admite más de 4096 caracteres. */
    private const MAX_LINEAS = 80;

    /** @var array<int, string> por orden: el primero es el de por defecto */
    private array $supers;
    /** @var callable */
    private $ia;

    public function __construct(?callable $ia = null)
    {
        $filas        = db_connect()->table('compra_supermercados')->where('visible', 1)->orderBy('orden')->orderBy('id')->get()->getResultArray();
        $this->supers = array_map('strval', array_column($filas, 'nombre', 'id'));
        $this->ia     = $ia ?? [RedEnlacesIA::class, 'llamar'];
    }

    /**
     * Respuesta a una pregunta del bot («sí», «de cero», «no»): citándola, o sin
     * citarla si es justo lo siguiente que se escribe. Null si no va de eso.
     */
    public function atender(int $chatId, ?string $citado, string $texto): ?string
    {
        $p = cache($this->clave($chatId));
        if (! is_array($p)) {
            return null;
        }
        $directo = $p['directo'];
        if ($directo) {
            $this->guardar($chatId, ['directo' => false] + $p);
        }
        if ($citado !== null ? ! str_ends_with(trim($citado), $p['pregunta']) : ! $directo) {
            return null;
        }

        $es      = static fn (string $palabras): bool => preg_match('/^\W*(?:' . $palabras . ')\W*$/iu', $texto) === 1;
        $deCero  = $es('(?:empieza |empezar |desde |de |a )*cero|l[ií]mpiala|b[oó]rrala');
        $si      = $es('s[ií]|s[ií],? (?:confirma(?:lo)?|vale|a[ñn][aá]del[oa]s?|ap[uú]ntal[oa]s?|b[oó]rral[oa]s?)|vale|ok|confirma(?:r|do|lo)?|a[ñn][aá]del[oa]s?|a[ñn]ad(?:e|ir)|ap[uú]ntal[oa]s?');
        $no      = $es('no|no,? (?:gracias|d[eé]jalo|cancela)|cancela(?:r|lo)?|d[eé]jal[oa]');
        if (! $deCero && ! $si && ! $no) {
            return null;
        }

        cache()->delete($this->clave($chatId));
        if ($no) {
            return '👌 No he tocado la lista.';
        }
        if ($p['accion'] === 'limpiar') {
            $n = $this->vaciar($p['supers']);

            return '🧹 Lista a cero: ' . ($n === 1 ? '1 cosa borrada.' : "{$n} cosas borradas.");
        }

        return $this->anadir($chatId, $p['items'], $deCero);
    }

    /** @throws \RuntimeException si falla la IA */
    public function apuntar(int $chatId, string $frase): string
    {
        $items = $this->interpretar($frase);
        if ($items === []) {
            return '🤔 No he entendido qué te falta. Dímelo así: «me falta leche, huevos y pan».';
        }

        // Lo dictado antes y aún sin contestar no se pierde: va en la misma pregunta
        $p = cache($this->clave($chatId));
        if (is_array($p) && $p['accion'] === 'anadir') {
            $items = $this->sinRepetir(array_merge($p['items'], $items));
        }

        return $this->proponer($chatId, $items);
    }

    /**
     * «Quita la leche»: de la lista y, si hay algo dictado esperando el «sí»,
     * también de ahí (y vuelve a preguntar con lo que quede).
     *
     * @throws \RuntimeException si falla la IA
     */
    public function quitar(int $chatId, string $frase): string
    {
        $p          = cache($this->clave($chatId));
        $pendientes = is_array($p) && $p['accion'] === 'anadir' ? $p['items'] : [];
        $todo       = array_merge($this->apuntado(), $pendientes);
        if ($todo === []) {
            return $this->texto();
        }

        $lineas = array_map(fn (int $n, array $i) => ($n + 1) . " | {$i['nombre']} | " . ($this->supers[$i['super']] ?? ''), array_keys($todo), $todo);
        $numeros = ['type' => 'array', 'items' => ['type' => 'integer']];
        $r = ($this->ia)(
            self::MODELO,
            'Una persona quiere quitar cosas de su lista de la compra. A veces viene de un audio y hay palabras mal transcritas. Te dan la '
            . 'lista (número | cosa | supermercado) y lo que dice. quitar: los números de lo que pide quitar; si la misma cosa sale dos '
            . 'veces, los dos. dudas: si lo que dice puede ser varias cosas distintas y no se sabe cuál, sus números van aquí y no en '
            . 'quitar. no_estan: lo que pide quitar y no está en la lista, con sus palabras.',
            "LISTA\n" . implode("\n", $lineas) . "\n\nLO QUE DICE\n{$frase}",
            [
                'type'                 => 'object',
                'additionalProperties' => false,
                'required'             => ['quitar', 'dudas', 'no_estan'],
                'properties'           => ['quitar' => $numeros, 'dudas' => $numeros, 'no_estan' => ['type' => 'array', 'items' => ['type' => 'string']]],
            ],
            2000
        );
        $elegidas = static fn (array $ns): array => array_intersect_key($todo, array_flip(array_map(static fn ($n) => (int) $n - 1, $ns)));
        $nombres  = fn (array $items): string => implode(', ', array_unique(array_map(fn (array $i) => $this->limpio($i['nombre']), $items)));
        $fuera    = $elegidas($r['quitar'] ?? []);
        $dudas    = array_diff_key($elegidas($r['dudas'] ?? []), $fuera);
        $noEstan  = array_filter(array_map(fn ($t) => $this->limpio((string) $t), $r['no_estan'] ?? []));

        $sal = [];
        if ($fuera !== []) {
            $this->borrar($fuera);
            $sal[] = '🗑 Quitado: ' . $nombres($fuera) . '.';
        }
        if ($dudas !== []) {
            $sal[] = '🤔 ¿Cuál quito? ' . $nombres($dudas) . '. Dímelo entero: «quita…».';
        }
        if ($noEstan !== []) {
            $sal[] = '🤷 No está en la lista: ' . implode(', ', $noEstan) . '.';
        }
        if ($sal === []) {
            $sal[] = '🤔 No he entendido qué quieres quitar.';
        }

        $quedan = array_values(array_filter($pendientes, fn (array $i) => ! $this->esta($i, $fuera)));
        if ($quedan === []) {
            cache()->delete($this->clave($chatId));
        }

        return implode("\n", $sal) . "\n\n" . ($quedan === [] ? $this->texto() : $this->proponer($chatId, $quedan));
    }

    /** Apunta directamente o, si ya había cosas, las enseña y pregunta. */
    private function proponer(int $chatId, array $items): string
    {
        $lista  = $this->apuntado();
        $nuevos = array_values(array_filter($items, fn (array $i) => ! $this->esta($i, $lista)));
        $ya     = array_values(array_filter($items, fn (array $i) => $this->esta($i, $lista)));
        if ($nuevos === []) {
            return "👌 Ya lo tenías todo apuntado.\n\n" . $this->texto();
        }
        if ($lista === [] || cache($this->clave($chatId) . '_vista')) {
            return $this->anadir($chatId, $items);
        }

        return $this->preguntar(
            $chatId,
            ['accion' => 'anadir', 'items' => $items],
            "🛒 *Ya tenías apuntado*\n" . $this->pintar($lista)
            . "\n\n➕ *Quieres añadir*\n" . $this->pintar($nuevos) . $this->avisoCantidades($nuevos)
            . ($ya ? "\n\n(Ya estaba: " . implode(', ', array_map(fn (array $i) => $this->limpio($i['nombre']), $ya)) . ')' : '')
            . "\n\n«sí» lo añade · «de cero» borra lo anterior y deja solo lo nuevo · «no» no toca nada"
        );
    }

    public function pedirLimpiar(int $chatId, string $supermercado = ''): string
    {
        $ids = $this->superIds($supermercado);
        if ($ids === []) {
            return $this->superDesconocido($supermercado);
        }
        // Con lo ya comprado incluido: también se borra, igual que en la web
        $lista = $this->apuntado($ids, true);
        if ($lista === []) {
            return $this->texto($supermercado);
        }

        return $this->preguntar(
            $chatId,
            ['accion' => 'limpiar', 'supers' => $ids],
            "🧹 *Voy a borrar esto de la lista*\n" . $this->pintar($lista) . "\n\n¿Lo borro? «sí» o «no»"
        );
    }

    public function texto(string $supermercado = ''): string
    {
        $ids = $this->superIds($supermercado);
        if ($ids === []) {
            return $this->superDesconocido($supermercado);
        }
        $lista = $this->apuntado($ids);
        $de    = count($ids) === 1 ? ' de ' . $this->limpio($this->supers[$ids[0]]) : '';

        return $lista === []
            ? "🛒 No tienes nada apuntado{$de}."
            : '🛒 *Lista de la compra* (' . count($lista) . ")\n" . $this->pintar($lista);
    }

    private function anadir(int $chatId, array $items, bool $deCero = false): string
    {
        $db = db_connect();
        $db->transException(true)->transStart();
        if ($deCero) {
            $this->vaciar(array_keys($this->supers));
        }
        foreach ($items as $i) {
            if ($i['producto'] !== null) {
                $db->table('compra_comprados')->where('producto_id', $i['producto'])->delete(); // vuelve a faltar
                if ($db->table('compra_faltantes')->where('producto_id', $i['producto'])->countAllResults() === 0) {
                    $db->table('compra_faltantes')->insert(['producto_id' => $i['producto']]);
                }
                continue;
            }
            $igual = $db->table('compra_sueltos')->where('supermercado_id', $i['super'])->where('nombre', $i['nombre'])->get()->getRowArray();
            if ($igual) {
                $db->table('compra_sueltos')->where('id', $igual['id'])->update(['comprado' => 0]);
            } else {
                $db->table('compra_sueltos')->insert(['supermercado_id' => $i['super'], 'nombre' => $i['nombre'], 'created_at' => date('Y-m-d H:i:s')]);
            }
        }
        $db->transComplete();

        cache()->delete($this->clave($chatId));
        cache()->save($this->clave($chatId) . '_vista', 1, self::SIN_PREGUNTAR);

        return '✅ Apuntado: ' . implode(', ', array_map(fn (array $i) => $this->limpio($i['nombre']), $items)) . '.'
            . $this->avisoCantidades($items) . "\n\n" . $this->texto();
    }

    /** Desapunta esas cosas (las que aún no estaban en la lista, simplemente no están). */
    private function borrar(array $items): void
    {
        $db = db_connect();
        $db->transException(true)->transStart();
        foreach ($items as $i) {
            if ($i['producto'] !== null) {
                $db->table('compra_faltantes')->where('producto_id', $i['producto'])->delete();
                $db->table('compra_comprados')->where('producto_id', $i['producto'])->delete();
            } else {
                $db->table('compra_sueltos')->where('supermercado_id', $i['super'])->where('nombre', $i['nombre'])->where('comprado', 0)->delete();
            }
        }
        $db->transComplete();
    }

    /** Borra lo apuntado y lo comprado de esos supermercados. Devuelve cuántas cosas había. */
    private function vaciar(array $superIds): int
    {
        if ($superIds === []) {
            return 0;
        }
        $db = db_connect();
        $n  = count($this->apuntado($superIds, true));
        $db->transException(true)->transStart();
        $ids = array_column($db->table('compra_productos')->select('id')->whereIn('supermercado_id', $superIds)->get()->getResultArray(), 'id');
        if ($ids) {
            $db->table('compra_faltantes')->whereIn('producto_id', $ids)->delete();
            $db->table('compra_comprados')->whereIn('producto_id', $ids)->delete();
        }
        $db->table('compra_sueltos')->whereIn('supermercado_id', $superIds)->delete();
        $db->transComplete();

        return $n;
    }

    /**
     * Lo que falta por comprar (y, con $comprados, también lo ya marcado como comprado).
     *
     * @return list<array{super:int, producto:?int, nombre:string}>
     */
    private function apuntado(?array $superIds = null, bool $comprados = false): array
    {
        $superIds ??= array_keys($this->supers);
        if ($superIds === []) {
            return [];
        }
        $db = db_connect();
        $q  = $db->table('compra_productos p')->select('p.id, p.supermercado_id, p.nombre')
            ->whereIn('p.supermercado_id', $superIds)
            ->where('EXISTS (SELECT 1 FROM compra_faltantes f WHERE f.producto_id = p.id)', null, false)
            ->orderBy('p.nombre');
        $s = $db->table('compra_sueltos')->whereIn('supermercado_id', $superIds)->orderBy('id');
        if (! $comprados) {
            $q->where('NOT EXISTS (SELECT 1 FROM compra_comprados c WHERE c.producto_id = p.id)', null, false);
            $s->where('comprado', 0);
        }

        $sal = [];
        foreach ($q->get()->getResultArray() as $f) {
            $sal[] = ['super' => (int) $f['supermercado_id'], 'producto' => (int) $f['id'], 'nombre' => $f['nombre']];
        }
        foreach ($s->get()->getResultArray() as $f) {
            $sal[] = ['super' => (int) $f['supermercado_id'], 'producto' => null, 'nombre' => $f['nombre']];
        }

        return $sal;
    }

    /** @return list<array{super:int, producto:?int, nombre:string, cantidad:string}> */
    private function interpretar(string $frase): array
    {
        if ($this->supers === []) {
            throw new \RuntimeException('No hay ningún supermercado visible en Compras.');
        }
        $productos = [];
        foreach (db_connect()->table('compra_productos')->whereIn('supermercado_id', array_keys($this->supers))->orderBy('id')->get()->getResultArray() as $p) {
            $productos[(int) $p['id']] = $p;
        }
        $catalogo = implode("\n", array_map(fn (array $p) => implode(' | ', [
            $p['id'], $p['nombre'], $this->supers[$p['supermercado_id']], $p['favorito'] ? 'habitual' : '',
        ]), $productos));
        $defecto  = array_key_first($this->supers);
        $supers   = implode("\n", array_map(static fn (int $id, string $n) => "{$id} | {$n}" . ($id === $defecto ? ' | por defecto' : ''), array_keys($this->supers), $this->supers));

        $r = ($this->ia)(
            self::MODELO,
            'Apuntas en la lista de la compra lo que una persona dice que le falta. A veces viene de un audio y hay palabras mal '
            . 'transcritas. Te dan los supermercados, el catálogo (id | producto | supermercado | habitual) y lo que dice. Devuelve una '
            . 'entrada por cada cosa que hay que comprar, en el orden en que la dice, y nada que no haya dicho. '
            . 'producto_id: el producto del catálogo que corresponde. Si encajan varios, primero el del supermercado que nombre; si no '
            . 'nombra ninguno, el habitual y, si sigue el empate, el del supermercado por defecto y el más corriente. Si nombra un '
            . 'supermercado, no elijas uno de otro. Si pide una variedad, marca o tipo que no es la del catálogo, o no hay nada '
            . 'equivalente, pon 0: no fuerces un parecido. '
            . 'nombre: cómo apuntarlo si producto_id es 0, corto, con mayúscula inicial y sin cantidad. '
            . 'supermercado_id: el que nombre para esa cosa, o 0 si no dice ninguno. '
            . 'cantidad: solo si la dice («3», «2 paquetes»); si no, vacío. «Un», «una» o «algo de» no son cantidad.',
            "SUPERMERCADOS\n{$supers}\n\nCATÁLOGO\n{$catalogo}\n\nLO QUE DICE\n{$frase}",
            [
                'type'                 => 'object',
                'additionalProperties' => false,
                'required'             => ['cosas'],
                'properties'           => ['cosas' => ['type' => 'array', 'items' => [
                    'type'                 => 'object',
                    'additionalProperties' => false,
                    'required'             => ['producto_id', 'nombre', 'supermercado_id', 'cantidad'],
                    'properties'           => [
                        'producto_id'     => ['type' => 'integer'],
                        'nombre'          => ['type' => 'string'],
                        'supermercado_id' => ['type' => 'integer'],
                        'cantidad'        => ['type' => 'string'],
                    ],
                ]]],
            ],
            4000
        );

        $items = [];
        foreach ($r['cosas'] ?? [] as $c) {
            $cantidad = $this->limpio((string) ($c['cantidad'] ?? ''));
            $p        = $productos[(int) ($c['producto_id'] ?? 0)] ?? null;
            if ($p) {
                $items[] = ['super' => (int) $p['supermercado_id'], 'producto' => (int) $p['id'], 'nombre' => $p['nombre'], 'cantidad' => $cantidad];
                continue;
            }
            $nombre = mb_substr($this->limpio((string) ($c['nombre'] ?? '')), 0, 200);
            if ($nombre === '') {
                continue;
            }
            $super   = (int) ($c['supermercado_id'] ?? 0);
            $items[] = [
                'super'    => isset($this->supers[$super]) ? $super : $defecto,
                'producto' => null,
                'nombre'   => $nombre . ($cantidad !== '' ? ' (' . mb_substr($cantidad, 0, 40) . ')' : ''),
                'cantidad' => '',
            ];
        }

        return $this->sinRepetir($items);
    }

    private function sinRepetir(array $items): array
    {
        $sal = [];
        foreach ($items as $i) {
            if (! $this->esta($i, $sal)) {
                $sal[] = $i;
            }
        }

        return $sal;
    }

    private function esta(array $item, array $lista): bool
    {
        foreach ($lista as $l) {
            if ($item['producto'] !== null
                ? $l['producto'] === $item['producto']
                : $l['super'] === $item['super'] && mb_strtolower($l['nombre']) === mb_strtolower($item['nombre'])) {
                return true;
            }
        }

        return false;
    }

    /** Agrupado por supermercado, en el orden de la web. */
    private function pintar(array $lista): string
    {
        $sobran = max(0, count($lista) - self::MAX_LINEAS);
        $grupos = [];
        foreach (array_slice($lista, 0, self::MAX_LINEAS) as $i) {
            $grupos[$i['super']][] = '- ' . $this->limpio($i['nombre']);
        }
        $sal = [];
        foreach ($this->supers as $id => $nombre) {
            if (isset($grupos[$id])) {
                $sal[] = '*' . $this->limpio($nombre) . "*\n" . implode("\n", $grupos[$id]);
            }
        }

        return implode("\n", $sal) . ($sobran ? "\n… y {$sobran} más" : '');
    }

    private function avisoCantidades(array $items): string
    {
        $con = array_filter($items, static fn (array $i) => ($i['cantidad'] ?? '') !== '');

        return $con === [] ? '' : "\n⚠️ La lista no guarda cantidades: "
            . implode(', ', array_map(fn (array $i) => $this->limpio($i['nombre']) . " ({$i['cantidad']})", $con));
    }

    /** @return list<int> todos si no se nombra ninguno; vacío si el nombrado no existe */
    private function superIds(string $nombre): array
    {
        $norm  = static fn (string $t): string => preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower($t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']));
        $busca = $norm($nombre);

        return $busca === ''
            ? array_keys($this->supers)
            : array_keys(array_filter($this->supers, static fn (string $s) => $norm($s) === $busca));
    }

    private function superDesconocido(string $nombre): string
    {
        return '🤔 No tengo el supermercado «' . $this->limpio($nombre) . '». Tienes: ' . $this->limpio(implode(', ', $this->supers)) . '.';
    }

    private function preguntar(int $chatId, array $pendiente, string $texto): string
    {
        // Telegram devuelve el mensaje citado sin los asteriscos del Markdown
        $this->guardar($chatId, $pendiente + ['directo' => true, 'pregunta' => trim(str_replace('*', '', $texto))]);

        return $texto;
    }

    private function guardar(int $chatId, array $pendiente): void
    {
        cache()->save($this->clave($chatId), $pendiente, HOUR);
    }

    private function clave(int $chatId): string
    {
        return 'braintogram_compra_' . $chatId;
    }

    /** Sin lo que rompería el Markdown de Telegram. */
    private function limpio(string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace(['_', '*', '`', '[', ']'], ' ', $texto)));
    }
}
