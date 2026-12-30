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

    protected $helpers = ['notas'];

    public function __construct()
    {
        $this->notas = new NotaModel();
    }

    /** Con $id, solo esa nota (esté archivada o no). Al buscar salen también las archivadas. */
    public function index(?int $id = null)
    {
        $sola       = $id !== null ? $this->notas->find($id) : null;
        if ($id !== null && $sola === null) {
            return redirect()->to(site_url('notas'))->with('error', 'Esa nota ya no existe.');
        }
        $q          = $sola ? '' : trim((string) $this->request->getGet('q'));
        $conEstados = $this->notas->conEstados();
        $ver        = $this->request->getGet('ver');
        $lista      = $q === '' && ! $sola && ($ver === 'archivadas' || ($ver === 'hechas' && $conEstados)) ? $ver : 'activas';

        if ($sola) {
            $this->notas->where('id', $id);
        } elseif ($q !== '') {
            $this->notas->buscar($q);
        } else {
            $this->notas->deLista($lista);
        }
        if ($conEstados) {
            $this->notas->orderBy('(archivada_at IS NULL AND fijada_at IS NOT NULL) DESC', '', false);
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
            'lista'      => $lista,
            'sola'       => $sola !== null,
            'q'          => $q,
            'terminos'   => $q !== '' ? (NotaModel::terminos($q) ?: [$q]) : [],
            'etiquetas'  => $sola ? [] : (new NotaModel())->etiquetas(),
            'conEstados' => $conEstados,
            'nActivas'   => (new NotaModel())->deLista('activas')->countAllResults(),
            'nHechas'    => $conEstados ? (new NotaModel())->deLista('hechas')->countAllResults() : 0,
            'nArchivo'   => (new NotaModel())->deLista('archivadas')->countAllResults(),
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

    /** Marca la nota como hecha o, si ya lo estaba, la devuelve a la lista. */
    public function hecha(int $id)
    {
        $nota = $this->nota($id);
        if (! $this->notas->conEstados()) {
            return $this->volver($id)->with('error', 'Para marcar notas como hechas falta lanzar la migración.');
        }
        $hecha = $nota['hecha_at'] === null;
        $this->notas->marcarHecha($id, $hecha);

        return $hecha ? $this->volver()->with('hecha', $id) : $this->volver($id);
    }

    /** Pone o quita la chincheta. */
    public function fijar(int $id)
    {
        $nota = $this->nota($id);
        if (! $this->notas->conEstados()) {
            return $this->volver($id)->with('error', 'Para fijar notas falta lanzar la migración.');
        }
        $this->notas->update($id, ['fijada_at' => $nota['fijada_at'] === null ? date('Y-m-d H:i:s') : null]);

        return $this->volver($id);
    }

    /** Archiva la nota; solo se elimina de verdad si ya estaba en Archivadas y se pide expresamente. */
    public function borrar(int $id)
    {
        $nota = $this->nota($id);
        if (! NotaModel::enArchivadas($nota)) {
            $this->notas->archivar($id);
        } elseif ($this->request->getPost('definitivo') === '1') {
            $this->notas->delete($id);
        }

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
