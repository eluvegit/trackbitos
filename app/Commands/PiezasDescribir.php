<?php

namespace App\Commands;

use App\Services\PiezaDescripcionIA;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class PiezasDescribir extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'piezas:describir';
    protected $description = 'La IA describe por su foto las piezas del inventario que faltan o han cambiado de foto. Se puede cortar y seguir.';
    protected $usage       = 'piezas:describir [--limite N] [--todas]';
    protected $options     = [
        '--limite' => 'Cuántas como mucho (para probar con unas pocas).',
        '--todas'  => 'Rehacer también las ya descritas.',
    ];

    public function run(array $params)
    {
        $ia = new PiezaDescripcionIA();
        if (! $ia->disponible()) {
            CLI::error('Falta la migración: ejecuta antes php spark migrate.');

            return EXIT_ERROR;
        }
        $faltan = $ia->pendientes(CLI::getOption('todas') !== null);
        CLI::write('Por describir: ' . count($faltan));
        if ($faltan === []) {
            return EXIT_SUCCESS;
        }
        if (! env('braintogram.anthropicApiKey')) {
            CLI::error('Falta la clave de la IA en el .env (braintogram.anthropicApiKey).');

            return EXIT_ERROR;
        }
        if ($limite = (int) CLI::getOption('limite')) {
            $faltan = array_slice($faltan, 0, $limite);
        }

        $bien = $seguidos = 0;
        foreach ($faltan as $i => $pieza) {
            CLI::write(sprintf('%d/%d  %s', $i + 1, count($faltan), $pieza['nombre']), 'cyan');
            try {
                CLI::write('       ' . $ia->describir($pieza));
                $bien++;
                $seguidos = 0;
            } catch (\RuntimeException $e) {
                CLI::error('       ' . $e->getMessage());
                if (++$seguidos >= 3) {
                    CLI::error('Tres fallos seguidos: paro. Mira writable/logs y vuelve a lanzarlo; lo hecho se conserva.');
                    break;
                }
            }
        }
        CLI::write("Descritas: {$bien}.", 'green');

        return $bien === count($faltan) ? EXIT_SUCCESS : EXIT_ERROR;
    }
}
