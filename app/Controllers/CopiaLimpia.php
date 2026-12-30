<?php

namespace App\Controllers;

use App\Services\CopiaLimpia as Servicio;

class CopiaLimpia extends BaseController
{
    public function descargar()
    {
        try {
            $sql = (new Servicio())->sql();
        } catch (\Throwable $e) {
            log_message('error', 'CopiaLimpia: {m}', ['m' => $e->getMessage()]);

            return redirect()->to(site_url('cuenta'))->with('error', 'No se ha podido preparar la copia.');
        }

        return $this->response->download('trackbitos-limpia-' . date('Y-m-d-Hi') . '.sql', $sql);
    }
}
