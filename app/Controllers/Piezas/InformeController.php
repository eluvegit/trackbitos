<?php

namespace App\Controllers\Piezas;

use App\Controllers\BaseController;
use App\Services\PiezaInformeImpresas;

/** Informe de lo impreso en un día (por defecto, el último), para compartirlo. */
class InformeController extends BaseController
{
    protected $helpers = ['url', 'form', 'piezas_imagenes'];

    private const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public function index()
    {
        $informe = new PiezaInformeImpresas();
        $dias    = $informe->dias();
        $dia     = (string) $this->request->getGet('dia');
        if (!isset($dias[$dia])) {
            $dia = (string) (array_key_first($dias) ?? '');
        }

        $nombres = [];
        foreach (array_keys($dias) as $d) {
            $t           = strtotime($d);
            $nombres[$d] = date('j', $t) . ' de ' . self::MESES[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
        }

        return view('piezas/informe_impresas', [
            'dias'    => $dias,
            'nombres' => $nombres,
            'dia'     => $dia,
            'datos'   => $dia === '' ? ['nuevas' => [], 'extra' => [], 'fallidas' => 0] : $informe->delDia($dia),
        ]);
    }
}
