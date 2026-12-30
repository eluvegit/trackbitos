<?php

namespace App\Controllers;

use App\Libraries\LoopsServicio;

/** Loops: una sola pantalla; cada botón es un POST que vuelve a ella. */
class Loops extends BaseController
{
    private LoopsServicio $servicio;

    public function __construct()
    {
        $this->servicio = new LoopsServicio();
    }

    public function index()
    {
        $vuelta = null;
        if ($id = (int) $this->request->getGet('vuelta')) {
            try {
                $vuelta = $this->servicio->unaVuelta($id);
            } catch (\InvalidArgumentException) {
                // Deshecha o borrada: se pinta la pantalla sin la hoja.
            }
        }
        $estado = $this->servicio->estado();
        $db     = db_connect();
        $ids    = array_merge([0], ...array_column(array_merge($estado['activo'], $estado['pausa'], $estado['retirado']), 'ids_tareas'));

        return view('loops/index', [
            'estado'  => $estado,
            'vuelta'  => $vuelta,
            'abrir'   => (int) $this->request->getGet('abrir'),
            'activar' => (int) $this->request->getGet('activar'),
            'tareas'  => $db->table('tasks')->select('id, title, category')->groupStart()->where('COALESCE(completed, 0) = 0', null, false)->orWhereIn('id', $ids)->groupEnd()
                ->orderBy('category')->orderBy('title')->get()->getResultArray(),
            'libros'  => $db->table('books')->select('id, title, current_page, total_pages')->whereIn('status', ['leyendo', 'pausado', 'quiero_leer'])
                ->orderBy("FIELD(status, 'leyendo', 'pausado', 'quiero_leer')", '', false)->orderBy('title')->get()->getResultArray(),
        ]);
    }

    public function crear()
    {
        return $this->hacer(function () {
            $id = $this->servicio->crear((string) $this->request->getPost('nombre'));

            return $this->servicio->uno($id)['estado'] === 'activo' ? '' : '?activar=' . $id;
        });
    }

    public function guardar(int $id)
    {
        return $this->hacer(function () use ($id) {
            // Un <select multiple> sin nada marcado no llega en el POST.
            $this->servicio->guardar($id, $this->request->getPost() + ['tareas_journal' => []]);

            return ['', 'Guardado.'];
        }, '?abrir=' . $id);
    }

    public function activar(int $id)
    {
        return $this->hacer(fn () => $this->servicio->activar($id, (int) $this->request->getPost('pausar')) ? '' : '?activar=' . $id);
    }

    public function apartar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->apartar($id, (string) $this->request->getPost('estado'));
        });
    }

    public function borrar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->borrar($id);

            return ['', 'Borrado.'];
        });
    }

    public function vuelta(int $id)
    {
        return $this->hacer(fn () => '?vuelta=' . $this->servicio->vuelta($id));
    }

    public function detalle(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->detalle($id, $this->request->getPost());
        });
    }

    public function vueltaBorrar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->borrarVuelta($id);

            return ['', 'Vuelta quitada.'];
        });
    }

    public function objetivoCrear(int $loopId)
    {
        return $this->hacer(function () use ($loopId) {
            $this->servicio->crearObjetivo($loopId, $this->request->getPost());

            return '?abrir=' . $loopId;
        }, '?abrir=' . $loopId);
    }

    public function objetivoGuardar(int $id)
    {
        return $this->hacer(fn () => '?abrir=' . $this->servicio->guardarObjetivo($id, $this->request->getPost()));
    }

    public function objetivoActivar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->activarObjetivo($id);
        });
    }

    public function objetivoCerrar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $r = $this->servicio->cerrarObjetivo($id, (string) $this->request->getPost('como'), (string) $this->request->getPost('despues'));

            return $r['falta'] ? ['?abrir=' . $r['loop'], 'La cola está vacía: apunta aquí el siguiente objetivo.'] : '';
        });
    }

    public function objetivoAmpliar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->ampliar($id);
        });
    }

    public function objetivoBorrar(int $id)
    {
        return $this->hacer(fn () => '?abrir=' . $this->servicio->borrarObjetivo($id));
    }

    /** $que devuelve la query a la que volver, o [query, aviso]. */
    private function hacer(callable $que, string $siFalla = '')
    {
        try {
            [$a, $aviso] = array_pad((array) ($que() ?? ''), 2, null);
        } catch (\InvalidArgumentException $e) {
            return redirect()->to(site_url('loops') . $siFalla)->with('error', $e->getMessage());
        }
        $r = redirect()->to(site_url('loops') . $a);

        return $aviso ? $r->with('success', $aviso) : $r;
    }
}
