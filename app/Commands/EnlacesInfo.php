<?php

namespace App\Commands;

use App\Services\EnlacesInfoService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class EnlacesInfo extends BaseCommand
{
    protected $group       = 'custom';
    protected $name        = 'enlaces:info';
    protected $description = 'Pide autor, texto y miniatura de los enlaces que aún no los tienen. Se puede cortar y seguir otro día.';
    protected $usage       = 'enlaces:info [--tope N] [--pausa S] [--reintentar] | --exportar | --importar';
    protected $options     = [
        '--tope'       => 'Cuántos como mucho en esta pasada (por defecto, todos).',
        '--pausa'      => 'Segundos entre enlaces (por defecto 1.5), para que no nos bloqueen.',
        '--reintentar' => 'Vuelve a probar también los que fallaron tres veces.',
        '--exportar'   => 'Guarda lo conseguido en writable/enlaces_info.json para llevarlo a otra copia.',
        '--importar'   => 'Carga writable/enlaces_info.json (sube antes la carpeta public/enlaces-img).',
    ];

    /** Fallos seguidos de un mismo servicio antes de dejarlo por hoy. */
    private const FALLOS_SEGUIDOS = 8;

    public function run(array $params)
    {
        $s    = new EnlacesInfoService();
        $ruta = WRITEPATH . 'enlaces_info.json';
        if (! $s->disponible()) {
            CLI::error('Falta la tabla: ejecuta antes php spark migrate.');

            return EXIT_ERROR;
        }
        try {
            if (CLI::getOption('exportar') !== null) {
                CLI::write($s->exportar($ruta) . ' enlaces guardados en ' . $ruta, 'green');

                return EXIT_SUCCESS;
            }
            if (CLI::getOption('importar') !== null) {
                $r = $s->importar($ruta);
                CLI::write("{$r['nuevas']} enlaces cargados" . ($r['sinImagen'] ? ", {$r['sinImagen']} sin miniatura porque no está en public/" . EnlacesInfoService::CARPETA : '') . '.', 'green');

                return EXIT_SUCCESS;
            }
        } catch (\Throwable $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        if (CLI::getOption('reintentar') !== null) {
            $s->reintentar();
        }
        $pausa = (float) (CLI::getOption('pausa') ?? 1.5);
        $urls  = $s->pendientes((int) (CLI::getOption('tope') ?: 100000));
        $total = count($urls);
        $n     = ['ok' => 0, 'nada' => 0, 'fallo' => 0];
        $seguidos = [];
        CLI::write("$total enlaces por completar.");

        foreach ($urls as $k => $url) {
            $servicio = EnlacesInfoService::servicio($url);
            if ($servicio !== 'web' && ($seguidos[$servicio] ?? 0) >= self::FALLOS_SEGUIDOS) {
                continue;
            }
            $i = $s->obtener($url);
            $n[$i['estado']]++;
            $seguidos[$servicio] = $i['estado'] === 'fallo' ? ($seguidos[$servicio] ?? 0) + 1 : 0;
            CLI::write(sprintf('%4d/%d  %-5s %-9s %s', $k + 1, $total, $i['estado'], $servicio, mb_strimwidth((string) ($i['titulo'] ?: $i['autor'] ?: $url), 0, 80, '…')), $i['estado'] === 'ok' ? null : 'yellow');
            if ($servicio !== 'web' && $seguidos[$servicio] === self::FALLOS_SEGUIDOS) {
                CLI::write("$servicio falla seguido: parece que nos bloquea. Lo dejo por esta vez; repite el comando más tarde.", 'red');
            }
            usleep((int) ($pausa * 1_000_000));
        }
        CLI::write("Con información: {$n['ok']}. No cuentan nada: {$n['nada']}. Fallidos: {$n['fallo']}. Quedan {$s->faltan()}.", 'green');

        return EXIT_SUCCESS;
    }
}
