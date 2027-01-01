<?php

namespace App\Controllers;

use App\Libraries\LoopsServicio;
use App\Models\JournalCategoryModel;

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
        $estado = $this->servicio->estado();
        $ids    = array_unique([(int) $this->request->getGet('tirada'), ...$estado['nuevas']]);

        return view('loops/index', [
            'estado'  => $estado,
            'avisos'  => array_filter(array_map($this->servicio->resultado(...), $ids)),
            'journal' => $this->tareasPorCategoria(),
            'abrir'   => (string) $this->request->getGet('abrir'),
        ]);
    }

    /**
     * Tareas de Journal para conectar: las abiertas (sin end_time; `completed` es solo el avance) y las que ya usa algún loop, aunque estén
     * terminadas. En el mismo orden de categorías que Journal. @return array<string, list<array>>
     */
    private function tareasPorCategoria(): array
    {
        $tareas = db_connect()->table('tasks')->select('id, title, category')->where("(end_time IS NULL OR CAST(end_time AS CHAR) = '0000-00-00 00:00:00')", null, false)
            ->orWhere("CONCAT('journal:', id) IN (SELECT fuente FROM loops WHERE fuente IS NOT NULL)", null, false)->orderBy('title')->get()->getResultArray();

        $grupos = array_fill_keys(array_column((new JournalCategoryModel())->getAll(), 'name'), []);
        foreach ($tareas as $t) {
            $grupos[trim((string) $t['category']) ?: 'Sin categoría'][] = $t;
        }

        return array_filter($grupos);
    }

    public function crear()
    {
        return $this->hacer(function () {
            $this->servicio->crear((string) $this->request->getPost('nombre'), $this->unidad(), (string) $this->request->getPost('quedan'), (string) $this->request->getPost('fuente'));
        }, '?abrir=nuevo');
    }

    public function guardar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->guardar($id, (string) $this->request->getPost('nombre'), $this->unidad(), (string) $this->request->getPost('quedan'), (string) $this->request->getPost('fuente'));
        }, '?abrir=' . $id);
    }

    public function ponerse(int $id)
    {
        return $this->hacer(fn () => '?tirada=' . $this->servicio->ponerse($id));
    }

    public function sumar(int $id)
    {
        return $this->hacer(fn () => '?tirada=' . $this->servicio->sumar($id, (int) $this->request->getPost('cantidad')));
    }

    public function quitarTirada(int $id)
    {
        return $this->hacer(function () use ($id) {
            $loop = $this->servicio->quitarTirada($id);

            return $this->request->getPost('seguir') ? '?abrir=' . $loop : '';
        });
    }

    public function archivar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->archivar($id, (bool) $this->request->getPost('si'));
        });
    }

    public function borrar(int $id)
    {
        return $this->hacer(function () use ($id) {
            $this->servicio->borrar($id);
        });
    }

    /** Una de las de siempre o la que se escriba. */
    private function unidad(): string
    {
        $u = (string) $this->request->getPost('unidad');

        return $u !== '' ? $u : (string) $this->request->getPost('otra');
    }

    private function hacer(callable $que, string $siFalla = '')
    {
        try {
            return redirect()->to(site_url('loops') . ($que() ?? ''));
        } catch (\InvalidArgumentException $e) {
            return redirect()->to(site_url('loops') . $siFalla)->with('error', $e->getMessage());
        }
    }
}
