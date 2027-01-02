<?php

namespace App\Controllers;

use App\Services\EnlacesPropuestas as Propuestas;

/**
 * «Sin título › Por filas»: confirmar de un vistazo lo que la IA ya ha puesto
 * a los enlaces sin título. Lo propuesto ya funciona en todas partes; aquí solo
 * se acepta (un toque), se corrige el título o se edita esa fila en un modal.
 * La revisión de uno en uno (Enlaces::revisionItem) sigue aparte.
 */
class EnlacesPropuestas extends BaseController
{
    private const POR_PAGINA = 40;
    private const CERTEZAS   = ['alta', 'media', 'baja'];

    private Propuestas $prop;

    public function __construct()
    {
        helper('enlaces');
        $this->prop = new Propuestas();
    }

    public function index()
    {
        if (! $this->prop->disponible()) {
            return view('enlaces/revision_filas', ['sinMigrar' => true]);
        }
        $db      = \Config\Database::connect();
        $certeza = (string) $this->request->getGet('certeza');
        $certeza = in_array($certeza, self::CERTEZAS, true) ? $certeza : '';
        $pagina  = max(1, (int) $this->request->getGet('p'));

        $base = fn () => $db->table('enlaces_items e')
            ->join('enlaces_propuestas p', 'p.item_id = e.id', 'left')
            ->where('e.titulo_ia', 1)->where('e.archivado_at', null);

        // Cuántos por certeza ('' = sin fila de propuesta, p. ej. puestos a mano antes)
        $cuentas = array_fill_keys(self::CERTEZAS, 0);
        foreach ($base()->select("COALESCE(p.certeza, '') AS c, COUNT(*) AS n")->groupBy('c')->get()->getResultArray() as $r) {
            $cuentas[$r['c']] = (int) $r['n'];
        }
        $total = array_sum($cuentas);

        $q = $base()->select('e.id, e.titulo, e.url, e.fecha, e.extra, e.relevancia, p.certeza');
        if ($certeza !== '') {
            $q->where('p.certeza', $certeza);
        }
        $filtrados = $certeza !== '' ? ($cuentas[$certeza] ?? 0) : $total;
        $filas = $q->orderBy("FIELD(p.certeza, 'alta', 'media', 'baja')", '', false)->orderBy('e.id', 'DESC')
            ->limit(self::POR_PAGINA, ($pagina - 1) * self::POR_PAGINA)->get()->getResultArray();

        return view('enlaces/revision_filas', [
            'sinMigrar'  => false,
            'filas'      => $this->hidratar($filas),
            'certeza'    => $certeza,
            'cuentas'    => $cuentas,
            'total'      => $total,
            'pagina'     => $pagina,
            'paginas'    => max(1, (int) ceil($filtrados / self::POR_PAGINA)),
            'categorias' => $db->table('enlaces_categorias')->select('id, nombre')->orderBy('nombre')->get()->getResultArray(),
            'faltan'     => $this->prop->faltan(),
            'sinNada'    => $this->sinNada(),
        ]);
    }

    /** AJAX: una tanda de leer + proponer + colocar. La página la repite mientras queden. */
    public function preparar()
    {
        session_write_close();
        set_time_limit(180);
        ignore_user_abort(true);
        $r = $this->prop->tanda();
        if ($r['error'] !== null && ! $r['propuestos'] && ! $r['leidos']) {
            return $this->response->setStatusCode(502)->setJSON($r);
        }

        return $this->response->setJSON($r + ['provisionales' => $this->prop->provisionales(), 'faltan' => $this->prop->faltan(), 'descansan' => (new \App\Services\EnlacesInfoService())->descansan()]);
    }

    /** AJAX: una tanda (una llamada a la IA) de «Rehacer títulos a ciegas». La página la repite. */
    public function rehacer()
    {
        session_write_close();
        set_time_limit(150);
        ignore_user_abort(true);
        try {
            $r = $this->prop->rehacerTanda();
        } catch (\RuntimeException $e) {
            return $this->response->setStatusCode(502)->setJSON(['error' => $e->getMessage()]);
        }

        return $this->response->setJSON($r + ['faltan' => $this->prop->paraRehacer()]);
    }

    /**
     * AJAX: acepta una fila. Sin más datos, tal cual está; con `titulo` (modal de
     * título) o con `editar=1` (modal completo: título, categorías, etiquetas).
     * Los modales mandan también `estrellas` (0–5).
     */
    public function aceptar(int $id)
    {
        $titulo = $this->request->getPost('titulo');
        $cats = $tags = null;
        if ($this->request->getPost('editar')) {
            $cats = array_map('intval', (array) ($this->request->getPost('categorias') ?? []));
            $tags = explode(',', (string) $this->request->getPost('etiquetas'));
        }
        if (! $this->prop->aceptar($id, $titulo === null ? null : (string) $titulo, $cats, $tags)) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Ponle un título de al menos 2 letras.']);
        }
        $estrellas = $this->request->getPost('estrellas');
        if ($estrellas !== null && $estrellas !== '') {
            \Config\Database::connect()->table('enlaces_items')->where('id', $id)
                ->update(['relevancia' => max(0, min(5, (int) $estrellas))]);
        }
        \App\Services\RedEnlacesIA::colocarAlTerminar($id);

        return $this->response->setJSON(['ok' => true, 'provisionales' => $this->prop->provisionales()]);
    }

    /** AJAX: acepta varias tal cual («Aceptar todas las de esta página»). */
    public function aceptarVarias()
    {
        $n = 0;
        foreach (array_unique(array_map('intval', (array) $this->request->getPost('ids'))) as $id) {
            $n += $id > 0 && $this->prop->aceptar($id) ? 1 : 0;
        }

        return $this->response->setJSON(['ok' => true, 'aceptadas' => $n, 'provisionales' => $this->prop->provisionales()]);
    }

    /** AJAX: «Fuera» = archivar, como en el Repaso (nunca se borra). */
    public function fuera(int $id)
    {
        \Config\Database::connect()->table('enlaces_items')->where('id', $id)->update(['archivado_at' => date('Y-m-d H:i:s')]);

        return $this->response->setJSON(['ok' => true, 'provisionales' => $this->prop->provisionales()]);
    }

    /** AJAX: estrellas (relevancia 0–5). No acepta la fila: puntuar y confirmar van por separado. */
    public function estrellas(int $id)
    {
        $v = max(0, min(5, (int) $this->request->getPost('v')));
        \Config\Database::connect()->table('enlaces_items')->where('id', $id)->update(['relevancia' => $v]);

        return $this->response->setJSON(['ok' => true, 'relevancia' => $v]);
    }

    /** AJAX: deshace el «Fuera». */
    public function desarchivar(int $id)
    {
        \Config\Database::connect()->table('enlaces_items')->where('id', $id)->update(['archivado_at' => null]);

        return $this->response->setJSON(['ok' => true, 'provisionales' => $this->prop->provisionales()]);
    }

    // ----------------------------------------------------------------- comunes

    /** Sin título y sin propuesta (la IA no supo o aún no ha pasado). */
    private function sinNada(): int
    {
        return \Config\Database::connect()->table('enlaces_items')->where('archivado_at', null)
            ->where("TRIM(COALESCE(titulo, '')) =", '')->countAllResults();
    }

    /** Añade categorías, etiquetas y miniatura/autor a cada fila. */
    private function hidratar(array $filas): array
    {
        if (! $filas) {
            return [];
        }
        $db  = \Config\Database::connect();
        $ids = array_column($filas, 'id');
        $filas = array_column($filas, null, 'id');
        foreach ($filas as &$f) {
            $f['cats'] = $f['tags'] = [];
        }
        unset($f);
        foreach ($db->table('enlaces_item_categorias ic')->select('ic.item_id, c.id, c.nombre')->join('enlaces_categorias c', 'c.id = ic.categoria_id')
            ->whereIn('ic.item_id', $ids)->orderBy('c.nombre')->get()->getResultArray() as $r) {
            $filas[$r['item_id']]['cats'][(int) $r['id']] = $r['nombre'];
        }
        foreach ($db->table('enlaces_item_etiquetas it')->select('it.item_id, t.nombre')->join('enlaces_etiquetas t', 't.id = it.etiqueta_id')
            ->whereIn('it.item_id', $ids)->orderBy('t.nombre')->get()->getResultArray() as $r) {
            $filas[$r['item_id']]['tags'][] = $r['nombre'];
        }
        $infos = (new \App\Services\EnlacesInfoService())->guardadas(array_column($filas, 'url'));
        foreach ($filas as &$f) {
            $f['info'] = $infos[$f['url']] ?? null;
        }
        unset($f);

        return array_values($filas);
    }
}
