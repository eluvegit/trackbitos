<?php

namespace App\Controllers;

use App\Libraries\TareasServicio;
use App\Services\WebPushService;

/** Tareas por niveles. Una sola pantalla: cada cambio va por POST y devuelve el estado entero. */
class Tareas extends BaseController
{
    private TareasServicio $servicio;

    public function __construct()
    {
        $this->servicio = new TareasServicio();
    }

    /** Con $id, se abre con esa tarea desplegada (enlaces del bot y de las notificaciones). */
    public function index(?int $id = null)
    {
        return view('tareas/index', [
            'estado' => $this->servicio->estado(),
            'abrir'  => $id,
        ]);
    }

    public function estado()
    {
        return $this->response->setJSON(['ok' => true] + $this->servicio->estado());
    }

    public function crear()
    {
        return $this->hacer(function () {
            $lista = (string) $this->request->getPost('lista');

            return ['id' => $this->servicio->crear((string) $this->request->getPost('titulo'), (int) $lista ?: 1, $lista === 'hoy')];
        });
    }

    public function cambiar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->cambiar($id, $this->request->getPost()));
    }

    public function posponer(int $id)
    {
        return $this->hacer(fn () => $this->servicio->posponer($id, (string) $this->request->getPost('cuanto')));
    }

    public function borrar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->borrar($id));
    }

    public function restaurar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->restaurar($id));
    }

    public function ordenar()
    {
        return $this->hacer(fn () => $this->servicio->ordenar((string) $this->request->getPost('lista'), (array) $this->request->getPost('ids')));
    }

    public function niveles()
    {
        return $this->hacer(fn () => $this->servicio->guardarNiveles((array) $this->request->getPost('nombres')));
    }

    public function pasoCrear(int $id)
    {
        return $this->hacer(fn () => $this->servicio->anadirPasos($id, (string) $this->request->getPost('texto')));
    }

    public function pasosOrdenar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->ordenarPasos($id, (array) $this->request->getPost('ids')));
    }

    public function pasoCambiar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->cambiarPaso($id, $this->request->getPost()));
    }

    public function pasoBorrar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->borrarPaso($id));
    }

    // -------------------------------------------------- notificaciones del móvil

    /** Clave pública del servidor: el navegador la necesita para suscribirse. */
    public function pushClave()
    {
        try {
            return $this->response->setJSON(['ok' => true, 'clave' => (new WebPushService())->clavePublica()]);
        } catch (\Throwable $e) {
            log_message('error', 'Push: {e}', ['e' => (string) $e]);

            return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'mensaje' => 'El servidor no puede crear la clave de las notificaciones.']);
        }
    }

    public function pushAlta()
    {
        $ok = (new WebPushService())->guardar(
            (string) $this->request->getPost('endpoint'),
            (string) $this->request->getPost('p256dh'),
            (string) $this->request->getPost('auth'),
            trim($this->request->getUserAgent()->getPlatform() . ' · ' . $this->request->getUserAgent()->getBrowser(), ' ·')
        );

        return $this->response->setStatusCode($ok ? 200 : 422)->setJSON(['ok' => $ok, 'mensaje' => $ok ? '' : 'El navegador ha dado unos datos que no valen.']);
    }

    public function pushBaja()
    {
        (new WebPushService())->quitar((string) $this->request->getPost('endpoint'));

        return $this->response->setJSON(['ok' => true]);
    }

    public function pushProbar()
    {
        $push = new WebPushService();
        $n    = $push->enviar([
            'titulo' => '🔔 Funciona',
            'texto'  => 'Así te llegarán los avisos de tus tareas.',
            'url'    => site_url('tareas'),
            'tag'    => 'prueba',
        ], (string) $this->request->getPost('endpoint'));

        return $this->response->setStatusCode($n ? 200 : 502)->setJSON(['ok' => $n > 0, 'mensaje' => $n ? 'Enviada. Tiene que salir en unos segundos.' : 'No se ha podido enviar: ' . implode('; ', $push->fallos) . '.']);
    }

    private function hacer(callable $que)
    {
        try {
            $extra = $que();
        } catch (\InvalidArgumentException $e) {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'mensaje' => $e->getMessage()] + $this->servicio->estado());
        }

        return $this->response->setJSON(['ok' => true] + (is_array($extra) ? $extra : []) + $this->servicio->estado());
    }
}
