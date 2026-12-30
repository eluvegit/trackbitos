<?php

namespace App\Controllers;

use App\Models\JournalCategoryModel;
use App\Services\Relacionado as Servicio;

class Relacionado extends BaseController
{
    public function index()
    {
        [$tipo, $id] = array_pad(explode(':', (string) $this->request->getGet('de'), 2), 2, '');
        $q  = mb_substr(trim((string) $this->request->getGet('q')), 0, 200);
        $id = (int) $id;

        if ($tipo === 'apartados') {
            return view('relacionado/_apartados', ['categorias' => (new JournalCategoryModel())->getAll()]);
        }

        $servicio = new Servicio();
        $r = match ($tipo) {
            'nota'      => $servicio->deNota($id),
            'journal'   => $servicio->deTarea($id),
            'categoria' => $servicio->deCategoria($id),
            default     => $servicio->deTexto($q),
        };

        return view('relacionado/_resultados', ['r' => $r]);
    }
}
