<?php

namespace App\Commands;

use App\Services\EnlacesPropuestas;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Lo mismo que el aviso «Preparando enlaces» de la web, pero de golpe: lee la
 * web de los sin título, la IA les propone título/categoría/etiquetas (ya en
 * uso, pendientes de confirmar en «Sin título») y se colocan en Descubre.
 */
class EnlacesPreparar extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'enlaces:preparar';
    protected $description = 'La IA pone título, categoría y etiquetas a los enlaces sin título y los coloca en Descubre. Se puede cortar y seguir.';
    protected $usage       = 'enlaces:preparar [--sin-leer] [--tandas N] | --recategorizar';
    protected $options     = [
        '--sin-leer' => 'No leer las webs (si enlaces_info ya viene importado o el servidor está bloqueado): propone con lo que haya.',
        '--tandas'   => 'Cuántas tandas como mucho (por defecto, hasta acabar).',
        '--recategorizar' => 'Solo vuelve a elegir las categorías de los provisionales (sin confirmar) con la guía de categorías actual. No toca títulos ni etiquetas.',
    ];

    public function run(array $params)
    {
        $p = new EnlacesPropuestas();
        if (! $p->disponible()) {
            CLI::error('Falta la migración: ejecuta antes php spark migrate.');

            return EXIT_ERROR;
        }
        if (! EnlacesPropuestas::hayIA()) {
            CLI::error('Falta la clave de la IA en el .env (braintogram.anthropicApiKey).');

            return EXIT_ERROR;
        }
        if (CLI::getOption('recategorizar') !== null) {
            return $this->recategorizar($p);
        }
        $leer   = CLI::getOption('sin-leer') === null;
        $tope   = (int) (CLI::getOption('tandas') ?: PHP_INT_MAX);
        $f      = $p->faltan();
        CLI::write("Sin título: {$f['total']} ({$f['leer']} por leer su web) · por colocar en Descubre: {$f['colocar']}");

        $total = ['leidos' => 0, 'propuestos' => 0, 'colocados' => 0];
        $antes = PHP_INT_MAX;
        $quietas = 0;
        for ($i = 1; $i <= $tope; $i++) {
            $r = $p->tanda($leer, 40);
            foreach ($total as $k => $_) {
                $total[$k] += $r[$k];
            }
            CLI::write(sprintf('Tanda %d: %d leídos · %d con título · %d colocados · quedan %d', $i, $r['leidos'], $r['propuestos'], $r['colocados'], $r['quedan']));
            if ($r['error'] !== null) {
                CLI::error($r['error']);
                if (! $r['leidos'] && ! $r['propuestos'] && ! $r['colocados']) {
                    return EXIT_ERROR;
                }
            }
            if (! $r['quedan']) {
                break;
            }
            // Sin avances varias veces seguidas: algo se ha atascado, mejor parar
            $quietas = $r['quedan'] >= $antes ? $quietas + 1 : 0;
            if ($quietas >= 3) {
                CLI::error('Tres tandas sin avanzar: paro. Mira writable/logs.');
                break;
            }
            $antes = $r['quedan'];
        }
        CLI::write("Hecho: {$total['leidos']} webs leídas, {$total['propuestos']} con título propuesto, {$total['colocados']} colocados en Descubre.", 'green');
        CLI::write('Revísalos cuando quieras en Enlaces › Sin título › Por filas.');

        return EXIT_SUCCESS;
    }

    private function recategorizar(EnlacesPropuestas $p): int
    {
        $total = $p->provisionales();
        CLI::write("Provisionales sin confirmar: $total. Repasando sus categorías con tu guía…");
        $desde   = 0;
        $vistos  = 0;
        $cambian = 0;
        while ($ids = $p->idsProvisionales($desde, 25)) {
            try {
                $cambios = $p->recategorizar($ids);
            } catch (\RuntimeException $e) {
                CLI::error('La IA ha fallado: ' . $e->getMessage() . ' Vuelve a ejecutarlo: los ya hechos no cambian.');

                return EXIT_ERROR;
            }
            foreach ($cambios as $c) {
                CLI::write("  #{$c['id']}  " . mb_strimwidth($c['titulo'], 0, 70, '…'));
                CLI::write('        ' . ($c['antes'] ? implode(', ', $c['antes']) : '(ninguna)') . ' → ' . implode(', ', $c['despues']), 'cyan');
            }
            $desde    = max($ids);
            $vistos  += count($ids);
            $cambian += count($cambios);
            CLI::write("  … $vistos de $total", 'dark_gray');
        }
        CLI::newLine();
        CLI::write("Hecho: $cambian de $vistos han cambiado de categoría. Confírmalos en Enlaces › Sin título › Por filas.", 'green');

        return EXIT_SUCCESS;
    }
}
