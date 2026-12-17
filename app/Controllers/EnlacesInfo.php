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
            'titulo' => $i ? mb_strimwidth((string) ($i['titulo'] ?: $i['autor'] ?: $url), 0, 90, '…') : '',
        ]);
    }
}
