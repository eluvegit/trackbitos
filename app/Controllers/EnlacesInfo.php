<?php

namespace App\Controllers;

use App\Services\EnlacesInfoService;

/** AJAX: autor, texto original y miniatura de los enlaces. No modifica los enlaces. */
class EnlacesInfo extends BaseController
{
    /** Lo que cuenta de sí misma una URL, para verlo en el formulario antes de guardar. */
    public function ver()
    {
        helper('enlaces');
        $url = (string) $this->request->getPost('url');
        session_write_close(); // que la espera no bloquee el resto de pestañas
        $i = (new EnlacesInfoService())->obtener($url);
        if (! $i || $i['estado'] !== 'ok') {
            return $this->response->setJSON(['ok' => false]);
        }

        return $this->response->setJSON([
            'ok'     => true,
            'titulo' => mb_strimwidth((string) $i['titulo'], 0, 200, '…'),
            'html'   => view('enlaces/_info', ['i' => $i]),
        ]);
    }

    /** Completa el siguiente enlace sin información. La pantalla de importar lo llama en bucle. */
    public function siguiente()
    {
        session_write_close();
        $s   = new EnlacesInfoService();
        $url = $s->pendientes(1)[0] ?? null;
        $i   = $url ? $s->obtener($url) : null;

        return $this->response->setJSON([
            'faltan' => $s->faltan(),
            'estado' => $i['estado'] ?? 'fin',
            'descansan' => $s->descansan(),
            'titulo' => $i ? mb_strimwidth((string) ($i['titulo'] ?: $i['autor'] ?: $url), 0, 90, '…') : '',
        ]);
    }

    /** Vuelve a mirar un «quizá roto». El listado lo llama en bucle, devolviendo el `desde` de la primera respuesta. */
    public function comprobar()
    {
        session_write_close();
        $s     = new EnlacesInfoService();
        $desde = (string) $this->request->getPost('desde');
        if (! preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $desde)) {
            $desde = date('Y-m-d H:i:s');
        }
        if (! $s->disponible()) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Falta pasar la migración.']);
        }

        return $this->response->setJSON($s->comprobarSiguiente($desde) + ['desde' => $desde, 'descansan' => $s->descansan()]);
    }
}
