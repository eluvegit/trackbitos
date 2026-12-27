<?php

namespace App\Controllers;

use App\Libraries\TareasServicio;
use App\Models\JournalCategoryModel;
use App\Models\NotaModel;
use App\Models\TareaModel;
use App\Models\TaskModel;
use CodeIgniter\Exceptions\PageNotFoundException;

/** Notas sin clasificar (las apunta sobre todo el bot, ver NotasBot). De aquí pueden pasar a Journal. */
class Notas extends BaseController
{
    private NotaModel $notas;

    public function __construct()
    {
        $this->notas = new NotaModel();
    }

    /** Con $id, solo esa nota (esté archivada o no). */
    public function index(?int $id = null)
    {
        $sola       = $id !== null ? $this->notas->find($id) : null;
        if ($id !== null && $sola === null) {
            return redirect()->to(site_url('notas'))->with('error', 'Esa nota ya no existe.');
        }
        $archivadas = $sola ? $sola['archivada_at'] !== null : $this->request->getGet('ver') === 'archivadas';
        $q          = trim((string) $this->request->getGet('q'));

        $this->notas->where($archivadas ? 'archivada_at IS NOT NULL' : 'archivada_at IS NULL', null, false);
        if ($sola) {
            $this->notas->where('id', $id);
        } elseif ($q !== '') {
            $this->notas->like('texto', $q);
        }
        $notas = $this->notas->orderBy('id', 'DESC')->paginate(50);

        // Si la tarea se borró en Journal, la nota se puede volver a pasar
        $taskIds = array_filter(array_column($notas, 'task_id'));
        $vivas   = $taskIds ? array_column((new TaskModel())->select('id')->whereIn('id', $taskIds)->findAll(), 'id') : [];
        $tareaIds = array_filter(array_column($notas, 'tarea_id'));
        $tareas   = $tareaIds ? array_column((new TareaModel())->select('id')->whereIn('id', $tareaIds)->findAll(), 'id') : [];
        foreach ($notas as &$n) {
            $n['tarea_id'] = in_array($n['tarea_id'] ?? null, $tareas) ? $n['tarea_id'] : null;
            $n['task_id'] = in_array($n['task_id'], $vivas) ? $n['task_id'] : null;
        }
        unset($n);

        return view('notas/index', [
            'notas'      => $notas,
            'pager'      => $this->notas->pager,
            'archivadas' => $archivadas,
            'sola'       => $sola !== null,
            'q'          => $q,
            'nActivas'   => (new NotaModel())->where('archivada_at', null)->countAllResults(),
            'nArchivo'   => (new NotaModel())->where('archivada_at IS NOT NULL', null, false)->countAllResults(),
            'niveles'    => (new TareasServicio())->niveles(),
            'categorias' => (new JournalCategoryModel())->getAll(),
        ]);
    }

    public function crear()
    {
        $texto = $this->texto();
        if ($texto !== '') {
            $this->notas->insert(['texto' => $texto]);
        }

        return redirect()->to(site_url('notas'));
    }

    public function editar(int $id)
    {
        $this->nota($id);
        $texto = $this->texto();
        if ($texto !== '') {
            $this->notas->update($id, ['texto' => $texto]);
        }

        return $this->volver($id);
    }

    public function archivar(int $id)
    {
        $nota = $this->nota($id);
        $this->notas->update($id, ['archivada_at' => $nota['archivada_at'] === null ? date('Y-m-d H:i:s') : null]);

        return $this->volver();
    }

    public function borrar(int $id)
    {
        $this->nota($id);
        $this->notas->delete($id);

        return $this->volver();
    }

    /** Crea la tarea en Journal con el texto completo en sus notas, y archiva la nota. */
    public function journal(int $id)
    {
        $nota      = $this->nota($id);
        $titulo    = mb_substr(trim((string) $this->request->getPost('titulo')), 0, 255);
        $categoria = (new JournalCategoryModel())->find((int) $this->request->getPost('categoria_id'));
        if ($titulo === '' || ! $categoria) {
            return $this->volver($id)->with('error', 'Para pasarla a Journal hacen falta un título y una categoría.');
        }
        if ($nota['task_id'] !== null && (new TaskModel())->find($nota['task_id'])) {
            return $this->volver($id)->with('error', 'Esa nota ya está en Journal.');
        }

        $db = db_connect();
        $db->transStart();
        $taskId = (new TaskModel())->insert([
            'title'     => $titulo,
            'category'  => $categoria['name'],
            'color'     => $categoria['color'] ?? '#000000',
            'amplitude' => 100,
            'completed' => 1,
            'note'      => trim($nota['texto']) === $titulo ? null : $nota['texto'],
        ], true);
        $this->notas->update($id, ['task_id' => $taskId, 'archivada_at' => date('Y-m-d H:i:s')]);
        $db->transComplete();
        if (! $db->transStatus()) {
            return $this->volver($id)->with('error', 'No se ha podido crear la tarea. La nota sigue aquí.');
        }

        return $this->volver()->with('en_journal', ['id' => $taskId, 'titulo' => $titulo, 'categoria' => $categoria['name']]);
    }

    /** Crea la tarea en la lista elegida («hoy» o un nivel) y archiva la nota. */
    public function tarea(int $id)
    {
        $nota  = $this->nota($id);
        $lista = (string) $this->request->getPost('lista');
        try {
            $tareaId = (new TareasServicio())->desdeNota($nota, (int) $lista ?: 1, $lista === 'hoy', (string) $this->request->getPost('titulo'));
        } catch (\Throwable $e) {
            log_message('error', 'Notas::tarea: {e}', ['e' => (string) $e]);

            return $this->volver($id)->with('error', 'No se ha podido crear la tarea. La nota sigue aquí.');
        }
        if ($tareaId === null) {
            return $this->volver($id)->with('error', 'Esa nota ya está en Tareas.');
        }

        return $this->volver()->with('en_tareas', $tareaId);
    }

    private function texto(): string
    {
        return trim(str_replace("\r\n", "\n", (string) $this->request->getPost('texto')));
    }

    private function nota(int $id): array
    {
        return $this->notas->find($id) ?? throw PageNotFoundException::forPageNotFound();
    }

    /** A la misma lista (búsqueda, archivadas) desde la que se pulsó, o a la nota si se estaba viendo sola. */
    private function volver(?int $id = null)
    {
        $origen = (string) $this->request->getServer('HTTP_REFERER');
        if ($id !== null && str_ends_with((string) parse_url($origen, PHP_URL_PATH), "/notas/{$id}")) {
            return redirect()->to(site_url("notas/{$id}"));
        }
        $query = parse_url($origen, PHP_URL_QUERY);

        return redirect()->to(site_url('notas') . ($query ? '?' . $query : '') . ($id ? "#nota-{$id}" : ''));
    }
}
