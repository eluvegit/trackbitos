<?php

namespace App\Controllers;

use App\Libraries\ResumenServicio;
use CodeIgniter\Exceptions\PageNotFoundException;

class Resumen extends BaseController
{
    public function index()
    {
        $ocultos = self::ocultos();

        return view('resumen/index', [
            'anios'      => ResumenServicio::actividad(),
            'ocultos'    => $ocultos,
            'bloqueadas' => (new ResumenServicio((int) date('Y'), (int) date('n'), $ocultos))->bloqueadas(),
        ]);
    }

    public function mes(int $anio, int $mes)
    {
        if ($mes < 1 || $mes > 12) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->ver($anio, $mes);
    }

    public function anio(int $anio)
    {
        return $this->ver($anio, null);
    }

    /** Qué resumen anunciar en el inicio: el que acaba de cerrarse, hasta que se abre o pasan 10 días. */
    public static function pendiente(?int $ahora = null): ?array
    {
        $ahora ??= time();
        if (in_array('avisos', self::ocultos(), true) || (int) date('j', $ahora) > 10) {
            return null;
        }
        $cerrado = strtotime('first day of last month', $ahora);
        $vistos  = explode(',', (string) ($_COOKIE['tb_resumen_visto'] ?? ''));
        $avisos  = [];
        if (date('n', $ahora) === '1' && ! in_array(date('Y', $cerrado), $vistos, true)) {
            $avisos[] = ['resumen/' . date('Y', $cerrado), 'Tu ' . date('Y', $cerrado) . ' está listo'];
        }
        if (! in_array(date('Y-n', $cerrado), $vistos, true)) {
            $avisos[] = ['resumen/' . date('Y/n', $cerrado), 'Tu ' . ResumenServicio::MESES[(int) date('n', $cerrado)] . ' está listo'];
        }

        return $avisos ?: null;
    }

    private function ver(int $anio, ?int $mes)
    {
        if ($anio < 2000 || sprintf('%d-%02d', $anio, $mes ?? 1) > date('Y-m')) {
            throw PageNotFoundException::forPageNotFound();
        }
        $servicio  = new ResumenServicio($anio, $mes, self::ocultos());
        $pantallas = $servicio->pantallas();
        if ($pantallas === []) {
            return redirect()->to(site_url('resumen'))->with('error', 'No hay nada que contar de ' . $servicio->titulo() . '.');
        }

        return view('resumen/ver', [
            'pantallas' => $pantallas,
            'titulo'    => $servicio->titulo(),
            'enCurso'   => $servicio->enCurso(),
            'portada'   => $mes === null ? 'Mira todo lo que has hecho en ' . $anio : 'Mira tu ' . $servicio->titulo(),
            'clave'     => $mes === null ? (string) $anio : $anio . '-' . $mes,
        ]);
    }

    private static function ocultos(): array
    {
        return array_values(array_intersect(explode(',', (string) ($_COOKIE['tb_resumen_off'] ?? '')), [...array_keys(ResumenServicio::MODULOS), 'avisos']));
    }
}
