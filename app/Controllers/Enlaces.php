<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\EnlacesModel;               // -> debe mapear a enlaces_items
use App\Models\EnlacesCategoriasModel;     // -> enlaces_categorias
use App\Models\EnlacesEtiquetasModel;      // -> enlaces_etiquetas
use App\Models\EnlaceCategoriasModel;      // -> enlaces_item_categorias
use App\Models\EnlaceEtiquetasModel;       // -> enlaces_item_etiquetas
use App\Models\EnlacesItemBloquesModel;

use DOMDocument;
use DOMXPath;

class Enlaces extends BaseController
{
    protected $enlaces;
    protected $categorias;
    protected $etiquetas;
    protected $enlaceCategorias;
    protected $enlaceEtiquetas;

    public function __construct()
    {
        $this->enlaces          = new EnlacesModel();
        $this->categorias       = new EnlacesCategoriasModel();
        $this->etiquetas        = new EnlacesEtiquetasModel();
        $this->enlaceCategorias = new EnlaceCategoriasModel();
        $this->enlaceEtiquetas  = new EnlaceEtiquetasModel();
        helper('enlaces');
    }

    /** Cuántos enlaces se listan sin buscar ni filtrar: los más recientes, para no dejar la pantalla en blanco. */
    private const RECIENTES_POR_DEFECTO = 30;

    /** Tope de resultados de una búsqueda antes de pedir que se afine. */
    private const TOPE_RESULTADOS = 50;

    /** Con el filtro «Quizá rotos» se listan más: la gracia es repasarlos y borrarlos de una vez. */
    private const TOPE_ROTOS = 200;

    /** Palabras de `q` que se tienen en cuenta (evita consultas absurdas si alguien pega un párrafo). */
    private const MAX_PALABRAS_BUSQUEDA = 8;

    public function index()
    {
        return view(enl_vista('enlaces/index'), $this->resolverBusqueda());
    }

    /**
     * AJAX (búsqueda en vivo): recalcula la búsqueda con los parámetros de la
     * URL y devuelve solo lo que cambia — la lista de resultados y los chips
     * ya renderizados, más los contadores y las etiquetas presentes para que
     * el JS refresque el picker. El resto de la página no se toca.
     */
    public function buscarResultados()
    {
        $data = $this->resolverBusqueda();

        return $this->response->setJSON([
            'resultados'       => view(enl_vista('enlaces/_resultados'), $data),
            'chips'            => view(enl_vista('enlaces/_chips'), $data),
            'total'            => count($data['enlaces']),
            'hayMas'           => $data['hayMas'],
            'modoReciente'     => $data['modoReciente'],
            'topeResultados'   => $data['topeResultados'],
            'panelActiveCount' => $data['panelActiveCount'],
            // Para refrescar el selector de etiquetas con las presentes en estos resultados.
            'tagsDisp'         => array_map(static fn($t) => [
                'id'     => (int) $t['etiqueta_id'],
                'nombre' => $t['nombre'],
                'count'  => (int) $t['total'],
            ], $data['tagsDisp']),
        ]);
    }

    /**
     * Lee los parámetros de búsqueda/filtro de la request y devuelve TODO lo
     * que la vista (o el fragmento AJAX) necesita para pintar los resultados.
     * Compartido por `index()` y `buscarResultados()`.
     */
    private function resolverBusqueda(): array
    {
        $req   = service('request');
        $db    = \Config\Database::connect();

        // --- Parámetros de filtro ---
        $q      = trim((string) $req->getGet('q'));
        // Multi-palabra: cada término tiene que aparecer (AND) en ALGÚN campo
        // — título, URL, nota, o el nombre de una categoría/etiqueta del enlace.
        $qWords = $q === ''
            ? []
            : array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_PALABRAS_BUSQUEDA);

        $visto  = $req->getGet('visto'); // '', '0', '1', 'arch' (solo archivados), 'rotos' (la web no respondió o no enseñó nada)
        $hayArchivo = $this->archivadoDisponible($db);
        if ($visto === 'arch' && !$hayArchivo) {
            $visto = '';
        }
        $hayInfo = (new \App\Services\EnlacesInfoService())->disponible();
        if ($visto === 'rotos' && !$hayInfo) {
            $visto = '';
        }
        $match  = strtolower((string) $req->getGet('match')) === 'all' ? 'all' : 'any';

        // cats puede venir como array (cats[]) o como string "1,2,3"
        $catsRaw = $req->getGet('cats');
        $cats = [];
        if (is_array($catsRaw)) {
            $cats = array_values(array_unique(array_map('intval', $catsRaw)));
        } elseif (is_string($catsRaw) && $catsRaw !== '') {
            $cats = array_values(array_unique(array_map('intval', explode(',', $catsRaw))));
        }

        // tags (texto) puede venir como array o como string "ia,dev"
        $tagsRaw = $req->getGet('tags');
        $tags = [];
        if (is_array($tagsRaw)) {
            $tags = array_values(array_unique(array_filter(array_map('trim', $tagsRaw))));
        } elseif (is_string($tagsRaw) && $tagsRaw !== '') {
            $tags = array_values(array_unique(array_filter(array_map('trim', explode(',', $tagsRaw)))));
        }

        // Resolver tags (nombres/slug) -> ids (solo para los venidos por texto)
        $tagIds = [];
        if (!empty($tags)) {
            $tagIds = $this->etiquetas
                ->select('id')
                ->groupStart()
                ->whereIn('slug', array_map(fn($t) => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $t)), $tags))
                ->orWhereIn('nombre', $tags)
                ->groupEnd()
                ->findColumn('id') ?? [];
        }

        // NUEVO: tags por checkboxes -> tag_ids[]
        $tagIdsFromCb = $req->getGet('tag_ids');
        if (is_array($tagIdsFromCb)) {
            $tagIds = array_values(array_unique(array_merge($tagIds, array_map('intval', $tagIdsFromCb))));
        }

        $hayFiltro = $q !== '' || in_array($visto, ['0', '1', 'arch', 'rotos'], true) || !empty($cats) || !empty($tagIds);

        // Nunca pantalla en blanco: sin búsqueda ni filtro se listan los más
        // recientes (por id, que es el orden de alta real — la fecha suele ser
        // la del import). Con búsqueda/filtro, hasta el tope y se pide afinar.
        $modoReciente = !$hayFiltro;
        $tope         = $visto === 'rotos' ? self::TOPE_ROTOS : self::TOPE_RESULTADOS;
        $limite       = $modoReciente ? self::RECIENTES_POR_DEFECTO : $tope;

        // Sirve para distinguir en la vista "no hay ningún enlace" de "hay,
        // pero estás viendo solo una parte".
        $totalEnlaces = (int) $db->table('enlaces_items')->countAllResults();

        // --- Query base ---
        $builder = $db->table('enlaces_items e')->select('e.*');

        // Texto libre (multi-palabra, AND, en cualquier campo o nombre de cat/etiqueta)
        if ($qWords) {
            $this->aplicarBusquedaTexto($builder, $qWords, $db);
        }

        // Puntuación de relevancia real (índice FULLTEXT sobre titulo/url/extra):
        // solo para ordenar, no filtra. Si el índice no está (migración sin
        // pasar), se ordena por fecha como siempre.
        $conRanking = $qWords && !$modoReciente && $this->fulltextDisponible($db);
        if ($conRanking) {
            $builder->select(
                'MATCH(e.titulo, e.url, e.extra) AGAINST (' . $db->escape($q) . ' IN NATURAL LANGUAGE MODE) AS _rel',
                false
            );
        }

        // Visto
        if ($visto === '0' || $visto === '1') {
            $builder->where('e.visto', (int)$visto);
        }

        // Quizá rotos: al leer la web no contestó, nos bloqueó o no enseñó nada.
        // Es una sospecha, no una certeza (Instagram o TikTok a veces solo bloquean).
        if ($visto === 'rotos') {
            $builder->select('MAX(ir.estado) AS info_estado', false)
                ->join('enlaces_info ir', 'ir.huella = MD5(TRIM(e.url))', 'inner', false)
                ->whereIn('ir.estado', ['fallo', 'nada']);
            // Los rotos de verdad, delante de los que solo bloquean
            if ((new \App\Services\EnlacesInfoService())->conMotivo()) {
                $roto = implode(' OR ', array_map(
                    static fn($m) => 'MAX(ir.motivo) LIKE ' . $db->escape($m . '%'),
                    \App\Services\EnlacesInfoService::MOTIVOS_ROTO
                ));
                $builder->select('MAX(ir.motivo) AS info_motivo', false)
                    ->orderBy("COALESCE($roto, 0) DESC", '', false);
            }
        }

        // Archivados ("Fuera" en el repaso): solo se ven con su filtro.
        if ($hayArchivo) {
            $builder->where($visto === 'arch' ? 'e.archivado_at IS NOT NULL' : 'e.archivado_at IS NULL', null, false);
        }

        // --- Filtro CATEGORÍAS ---
        if (!empty($cats)) {
            $builder->join('enlaces_item_categorias eic', 'eic.item_id = e.id', 'inner');

            if ($match === 'any') {
                $builder->whereIn('eic.categoria_id', $cats);
                $builder->groupBy('e.id');
            } else {
                $builder->whereIn('eic.categoria_id', $cats)
                    ->groupBy('e.id')
                    ->having('COUNT(DISTINCT eic.categoria_id) >=', count($cats));
            }
        }

        // --- Filtro ETIQUETAS ---
        if (!empty($tagIds)) {
            $builder->join('enlaces_item_etiquetas eie', 'eie.item_id = e.id', 'inner');

            if ($match === 'any') {
                $builder->whereIn('eie.etiqueta_id', $tagIds);
                $builder->groupBy('e.id');
            } else {
                $builder->whereIn('eie.etiqueta_id', $tagIds)
                    ->groupBy('e.id')
                    ->having('COUNT(DISTINCT eie.etiqueta_id) >=', count($tagIds));
            }
        }

        // Si no se pidió ALL en ningún filtro, aún necesitamos un groupBy al tener joins múltiples
        if (empty($builder->QBGroupBy)) {
            $builder->groupBy('e.id');
        }

        if ($modoReciente) {
            $builder->orderBy('e.id', 'DESC');
        } elseif ($conRanking) {
            $builder->orderBy('_rel', 'DESC')->orderBy('e.fecha', 'DESC')->orderBy('e.id', 'DESC');
        } else {
            $builder->orderBy('e.fecha', 'DESC')->orderBy('e.id', 'DESC');
        }

        // Una fila de más: si viene, es que hay que pedir que se afine.
        $filas   = $builder->get($limite + 1)->getResultArray();
        $hayMas  = count($filas) > $limite;
        $enlaces = array_slice($filas, 0, $limite);

        $pendientesRevision = (int) $db->table('enlaces_items')
            ->selectCount('id', 'c')->where($this->sinConfirmarSql(), null, false)
            ->get()->getRow('c');

        // Carga para filtros y chips
        $categorias = $this->categorias->orderBy('nombre', 'ASC')->findAll();
        $etiquetas  = $this->etiquetas->orderBy('nombre', 'ASC')->findAll();

        // Hidratar relaciones para pintar chips (usando nombres de las maestras)
        $ids = array_column($enlaces, 'id');
        $catsPorEnlace = $tagsPorEnlace = [];
        if ($ids) {
            // Categorías por item
            $rows = $db->table('enlaces_item_categorias eic')
                ->select('eic.item_id, c.id, c.nombre, c.slug')
                ->join('enlaces_categorias c', 'c.id = eic.categoria_id')
                ->whereIn('eic.item_id', $ids)
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $catsPorEnlace[$r['item_id']][] = ['id' => $r['id'], 'nombre' => $r['nombre'], 'slug' => $r['slug']];
            }

            // Etiquetas por item
            $rows = $db->table('enlaces_item_etiquetas eie')
                ->select('eie.item_id, t.id, t.nombre, t.slug')
                ->join('enlaces_etiquetas t', 't.id = eie.etiqueta_id')
                ->whereIn('eie.item_id', $ids)
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $tagsPorEnlace[$r['item_id']][] = ['id' => $r['id'], 'nombre' => $r['nombre'], 'slug' => $r['slug']];
            }
        }

        // Autor, texto original y miniatura (tabla enlaces_info), por URL
        $infoPorUrl = (new \App\Services\EnlacesInfoService())->guardadas(array_column($enlaces, 'url'));

        // Conteo de enlaces por categoría (global; rápido y simple)
        $conteos = $db->table('enlaces_item_categorias ec')
            ->select('ec.categoria_id, COUNT(*) AS total')
            ->groupBy('ec.categoria_id')
            ->get()->getResultArray();

        $catCount = [];
        foreach ($conteos as $r) {
            $catCount[(int)$r['categoria_id']] = (int)$r['total'];
        }

        // Ordenar categorías: más usadas primero; empate por nombre
        usort($categorias, function ($a, $b) use ($catCount) {
            $ta = $catCount[$a['id']] ?? 0;
            $tb = $catCount[$b['id']] ?? 0;
            if ($ta === $tb) return strcasecmp($a['nombre'], $b['nombre']);
            return $tb <=> $ta;
        });

        // NUEVO: Etiquetas disponibles en los resultados mostrados + conteo
        $tagsDisp = [];
        if ($ids) {
            $rows = $db->table('enlaces_item_etiquetas ee')
                ->select('ee.etiqueta_id, t.nombre, t.slug, COUNT(*) AS total')
                ->join('enlaces_etiquetas t', 't.id = ee.etiqueta_id')
                ->whereIn('ee.item_id', $ids)
                ->groupBy('ee.etiqueta_id, t.nombre, t.slug')
                ->orderBy('total', 'DESC')
                ->orderBy('t.nombre', 'ASC')
                ->get()->getResultArray();
            $tagsDisp = $rows;
        }

        // Selección actual de tags por IDs (de texto + checkboxes)
        $tagIdsSel = $tagIds;

        // --- Chips de filtros activos + contador (para el botón "Filtros" y el panel) ---
        $catById = array_column($categorias, 'nombre', 'id');
        $tagById = array_column($etiquetas, 'nombre', 'id');

        $baseParams = array_filter([
            'q'     => $q,
            'visto' => $visto,
            'match' => $match,
        ], fn($v) => $v !== '' && $v !== null);

        $chipsActivos = [];
        foreach ($cats as $cid) {
            if (!isset($catById[$cid])) continue;
            $chipsActivos[] = [
                'texto' => $catById[$cid],
                'url'   => $this->urlBusqueda($baseParams + [
                    'cats'     => array_values(array_diff($cats, [$cid])),
                    'tag_ids'  => $tagIdsSel,
                ]),
            ];
        }
        foreach ($tagIdsSel as $tid) {
            if (!isset($tagById[$tid])) continue;
            $chipsActivos[] = [
                'texto' => $tagById[$tid],
                'url'   => $this->urlBusqueda($baseParams + [
                    'cats'     => $cats,
                    'tag_ids'  => array_values(array_diff($tagIdsSel, [$tid])),
                ]),
            ];
        }
        if (in_array($visto, ['0', '1', 'arch', 'rotos'], true)) {
            $chipsActivos[] = [
                'texto' => ['0' => 'No vistos', '1' => 'Vistos', 'arch' => 'Archivados', 'rotos' => 'Quizá rotos'][$visto],
                'url'   => $this->urlBusqueda(array_filter([
                    'q' => $q, 'match' => $match,
                ], fn($v) => $v !== '' && $v !== null) + ['cats' => $cats, 'tag_ids' => $tagIdsSel]),
            ];
        }
        if ($q !== '') {
            $chipsActivos[] = [
                'texto' => '"' . $q . '"',
                'url'   => $this->urlBusqueda(array_filter([
                    'visto' => $visto, 'match' => $match,
                ], fn($v) => $v !== '' && $v !== null) + ['cats' => $cats, 'tag_ids' => $tagIdsSel]),
            ];
        }

        // Cuenta solo lo que vive dentro del panel colapsable (para el badge y el auto-expandir)
        $panelActiveCount = count($cats) + count($tagIdsSel) + (in_array($visto, ['0', '1', 'arch', 'rotos'], true) ? 1 : 0);

        // "Coincidió en…": para cada resultado, en qué casó la búsqueda —
        // título / URL / nota / categoría «X» / etiqueta «Y». Se calcula sobre
        // lo ya hidratado, sin más consultas.
        $coincidencias = [];
        if ($qWords) {
            foreach ($enlaces as $e) {
                $motivos = [];
                $titulo  = mb_strtolower((string) $e['titulo']);
                $url     = mb_strtolower((string) $e['url']);
                $nota    = mb_strtolower(strip_tags((string) ($e['extra'] ?? '')));
                $info    = $infoPorUrl[$e['url']] ?? [];
                $autor   = mb_strtolower((string) ($info['autor'] ?? ''));
                $orig    = mb_strtolower(($info['titulo'] ?? '') . ' ' . ($info['texto'] ?? ''));

                foreach ($qWords as $w) {
                    $wl = mb_strtolower($w);
                    if (mb_strpos($titulo, $wl) !== false) {
                        $motivos['título'] = true;
                    } elseif (mb_strpos($url, $wl) !== false) {
                        $motivos['URL'] = true;
                    } elseif ($nota !== '' && mb_strpos($nota, $wl) !== false) {
                        $motivos['nota'] = true;
                    } elseif (mb_strpos($autor, $wl) !== false) {
                        $motivos['autor'] = true;
                    } elseif (mb_strpos($orig, $wl) !== false) {
                        $motivos['texto original'] = true;
                    }
                    foreach ($catsPorEnlace[$e['id']] ?? [] as $c) {
                        if (mb_strpos(mb_strtolower($c['nombre']), $wl) !== false) {
                            $motivos['categoría «' . $c['nombre'] . '»'] = true;
                        }
                    }
                    foreach ($tagsPorEnlace[$e['id']] ?? [] as $t) {
                        if (mb_strpos(mb_strtolower($t['nombre']), $wl) !== false) {
                            $motivos['etiqueta «' . $t['nombre'] . '»'] = true;
                        }
                    }
                }
                $coincidencias[$e['id']] = array_keys($motivos);
            }
        }

        // Si el resultado se topó: 2-3 etiquetas presentes en estos resultados
        // como atajo para acotar (datos ya calculados en $tagsDisp).
        $sugerenciasRefinar = [];
        if ($hayMas) {
            foreach ($tagsDisp as $td) {
                $tid = (int) $td['etiqueta_id'];
                if (in_array($tid, $tagIdsSel, true)) {
                    continue;
                }
                $sugerenciasRefinar[] = [
                    'texto' => $td['nombre'],
                    'total' => (int) $td['total'],
                    // Acotar = sumar la etiqueta con «Todas» (AND): con «Cualquiera»
                    // cada etiqueta añadida ampliaría los resultados en vez de reducirlos.
                    'url'   => $this->urlBusqueda(['match' => 'all'] + $baseParams + [
                        'cats'    => $cats,
                        'tag_ids' => array_values(array_merge($tagIdsSel, [$tid])),
                    ]),
                ];
                if (count($sugerenciasRefinar) >= 3) {
                    break;
                }
            }
        }

        return [
            'enlaces'          => $enlaces,
            'categorias'       => $categorias,
            'catCount'         => $catCount,
            'etiquetas'        => $etiquetas,
            'catsPorEnlace'    => $catsPorEnlace,
            'tagsPorEnlace'    => $tagsPorEnlace,
            'infoPorUrl'       => $infoPorUrl,
            'cats'             => $cats,
            'tags'             => $tags,       // si sigues mostrando el input de texto
            'tagIdsSel'        => $tagIdsSel,  // seleccion actual (IDs)
            'tagsDisp'         => $tagsDisp,   // etiquetas disponibles en estos resultados
            'q'                => $q,
            'qWords'           => $qWords,
            'visto'            => $visto,
            'hayArchivo'       => $hayArchivo,
            'hayInfo'          => $hayInfo,
            'match'            => $match,
            'chipsActivos'      => $chipsActivos,
            'panelActiveCount'  => $panelActiveCount,
            'pendientesRevision' => $pendientesRevision,
            'totalEnlaces'      => $totalEnlaces,
            'modoReciente'      => $modoReciente,
            'hayMas'            => $hayMas,
            'coincidencias'     => $coincidencias,
            'sugerenciasRefinar' => $sugerenciasRefinar,
            'topeResultados'    => $tope,
        ];
    }

    /**
     * URL del buscador con estos parámetros. Las listas van como `cats[]=1`
     * (sin índice): `http_build_query` las escribe `cats[0]=1`, que PHP entiende
     * pero el JS de la búsqueda en vivo no (perdía el filtro al pinchar).
     */
    private function urlBusqueda(array $params): string
    {
        $qs = preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query($params));

        return site_url('enlaces') . ($qs !== '' ? '?' . $qs : '');
    }

    /**
     * Añade a un builder sobre `enlaces_items e` la búsqueda de texto libre:
     * una palabra por término en AND, y cada término casa si aparece en el
     * título, la URL, la nota (`extra`), el autor o texto originales
     * (`enlaces_info`) o el nombre de alguna categoría o etiqueta del enlace. Lo de categorías/etiquetas va como EXISTS y no
     * como JOIN para no dejar fuera los enlaces que no tienen ninguna.
     *
     * @param \CodeIgniter\Database\BaseBuilder    $builder
     * @param list<string>                         $words
     * @param \CodeIgniter\Database\BaseConnection  $db
     */
    private function aplicarBusquedaTexto($builder, array $words, $db): void
    {
        $conInfo = (new \App\Services\EnlacesInfoService())->disponible();
        foreach ($words as $w) {
            $like = $db->escape('%' . $db->escapeLikeString($w) . '%');
            $builder->groupStart();
            if ($conInfo) {
                $builder->orWhere(
                    "EXISTS (SELECT 1 FROM enlaces_info _i WHERE _i.huella = MD5(TRIM(e.url)) "
                    . "AND CONCAT_WS(' ', _i.autor, _i.titulo, _i.texto) LIKE {$like} ESCAPE '!')",
                    null,
                    false
                );
            }
            $builder
                ->orLike('e.titulo', $w)
                ->orLike('e.url', $w)
                ->orLike('e.extra', $w)
                ->orWhere(
                    "EXISTS (SELECT 1 FROM enlaces_item_categorias _c "
                    . "JOIN enlaces_categorias _cn ON _cn.id = _c.categoria_id "
                    . "WHERE _c.item_id = e.id AND _cn.nombre LIKE {$like} ESCAPE '!')",
                    null,
                    false
                )
                ->orWhere(
                    "EXISTS (SELECT 1 FROM enlaces_item_etiquetas _t "
                    . "JOIN enlaces_etiquetas _tn ON _tn.id = _t.etiqueta_id "
                    . "WHERE _t.item_id = e.id AND _tn.nombre LIKE {$like} ESCAPE '!')",
                    null,
                    false
                )
                ->groupEnd();
        }
    }

    /** Memo por request: ¿existe el índice FULLTEXT de enlaces_items? */
    private static ?bool $ftDisponible = null;

    /**
     * ¿Está el índice FULLTEXT (`ft_enlaces_items_titulo_url_extra`)? Se
     * comprueba para no lanzar `MATCH ... AGAINST` si el código se ha
     * desplegado antes de pasar la migración — en ese caso la búsqueda
     * sigue funcionando, solo que ordenada por fecha.
     */
    private function fulltextDisponible($db): bool
    {
        if (self::$ftDisponible === null) {
            self::$ftDisponible = (bool) $db->query(
                "SELECT COUNT(*) c FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'enlaces_items'
                   AND INDEX_NAME = 'ft_enlaces_items_titulo_url_extra'"
            )->getRow()->c;
        }

        return self::$ftDisponible;
    }

    /** Memo por request: ¿existe ya `enlaces_items.archivado_at`? */
    private static ?bool $archivoDisponible = null;

    /**
     * ¿Está la columna `archivado_at` (migración del repaso)? Igual que el
     * FULLTEXT: si el código llega antes que la migración, el listado sigue
     * funcionando, solo que sin filtro de archivados.
     */
    private function archivadoDisponible($db): bool
    {
        return self::$archivoDisponible ??= $db->fieldExists('archivado_at', 'enlaces_items');
    }

    /**
     * AJAX: etiquetas disponibles según las categorías (y búsqueda) seleccionadas
     * en vivo en el formulario, sin haber aplicado aún los filtros. Se usa para
     * refrescar el selector de etiquetas al tocar una categoría.
     */
    public function etiquetasDisponibles()
    {
        $req = service('request');
        $db  = \Config\Database::connect();

        $catsRaw = $req->getGet('cats');
        $cats = [];
        if (is_array($catsRaw)) {
            $cats = array_values(array_unique(array_map('intval', $catsRaw)));
        } elseif (is_string($catsRaw) && $catsRaw !== '') {
            $cats = array_values(array_unique(array_map('intval', explode(',', $catsRaw))));
        }

        $q = trim((string) $req->getGet('q'));
        $qWords = $q === ''
            ? []
            : array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY), 0, self::MAX_PALABRAS_BUSQUEDA);

        $builder = $db->table('enlaces_items e')->select('e.id');
        if ($this->archivadoDisponible($db)) {
            $builder->where('e.archivado_at IS NULL', null, false);
        }

        if ($qWords) {
            $this->aplicarBusquedaTexto($builder, $qWords, $db);
        }

        if (!empty($cats)) {
            $builder->join('enlaces_item_categorias eic', 'eic.item_id = e.id', 'inner')
                ->whereIn('eic.categoria_id', $cats)
                ->groupBy('e.id');
        }

        $ids = array_column($builder->get()->getResultArray(), 'id');

        $tags = [];
        if ($ids) {
            $tags = $db->table('enlaces_item_etiquetas ee')
                ->select('ee.etiqueta_id AS id, t.nombre, COUNT(*) AS total')
                ->join('enlaces_etiquetas t', 't.id = ee.etiqueta_id')
                ->whereIn('ee.item_id', $ids)
                ->groupBy('ee.etiqueta_id, t.nombre')
                ->orderBy('total', 'DESC')
                ->orderBy('t.nombre', 'ASC')
                ->get()->getResultArray();
        }

        return $this->response->setJSON(['tags' => $tags]);
    }


    public function crear()
    {
        $categorias = $this->categorias->orderBy('nombre', 'ASC')->findAll();
        $etiquetas  = $this->etiquetas->orderBy('nombre', 'ASC')->findAll();
        return view(enl_vista('enlaces/crear'), compact('categorias', 'etiquetas'));
    }



    public function editar($id)
    {
        $enlace = $this->enlaces->find($id);
        if (!$enlace) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }
        $categorias = $this->categorias->orderBy('nombre', 'ASC')->findAll();
        $etiquetas  = $this->etiquetas->orderBy('nombre', 'ASC')->findAll();

        $selCats    = $this->enlaceCategorias->where('item_id', $id)->findColumn('categoria_id') ?? [];
        $selTagsIds = $this->enlaceEtiquetas->where('item_id', $id)->findColumn('etiqueta_id') ?? [];
        $selTagNames = [];
        if ($selTagsIds) {
            $rows = $this->etiquetas->whereIn('id', $selTagsIds)->findAll();
            foreach ($rows as $t) $selTagNames[] = $t['nombre'];
        }

        return view(enl_vista('enlaces/editar'), compact('enlace', 'categorias', 'etiquetas', 'selCats', 'selTagNames'));
    }

    public function guardar()
    {
        $db = \Config\Database::connect();
        $db->transStart();

        $data = [
            'titulo'     => trim((string)$this->request->getPost('titulo')),
            'url'        => trim((string)$this->request->getPost('url')),
            'visto'      => $this->request->getPost('visto') ? 1 : 0,
            'relevancia' => (int)$this->request->getPost('relevancia'),
            'fecha'      => $this->request->getPost('fecha') ?: date('Y-m-d'),
            'extra'      => $this->request->getPost('extra') ?: null,
        ];

        // Inserta con validación del Model
        $id = $this->enlaces->insert($data);
        if ($id === false) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar: ' . json_encode($this->enlaces->errors()));
        }

        // Categorías (ids)
        $categorias = $this->request->getPost('categorias') ?? [];
        foreach ($categorias as $cid) {
            $cid = (int)$cid;
            if ($cid > 0) {
                $this->enlaceCategorias->insert(['item_id' => $id, 'categoria_id' => $cid]);
            }
        }

        // Etiquetas (por nombre, coma-separado)
        // Etiquetas (por nombre, coma-separado)
        $tagsString = trim((string)$this->request->getPost('etiquetas'));
        if ($tagsString !== '') {
            $nombres = array_values(array_unique(array_filter(array_map('trim', explode(',', $tagsString)))));
            foreach ($nombres as $nombre) {
                if ($nombre === '') continue;

                $tid = $this->getOrCreateEtiquetaId($nombre);
                if ($tid > 0) {
                    // evita duplicado (por si llega repetida)
                    $ya = $this->enlaceEtiquetas
                        ->where(['item_id' => $id, 'etiqueta_id' => $tid])
                        ->first();
                    if (!$ya) {
                        $this->enlaceEtiquetas->insert(['item_id' => $id, 'etiqueta_id' => $tid]);
                    }
                }
            }
        }


        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->back()->withInput()->with('error', 'Fallo de transacción al guardar.');
        }
        \App\Services\RedEnlacesIA::colocarAlTerminar((int) $id); // ficha + grupo en Descubre, sin hacer esperar

        return redirect()->to(site_url('enlaces'))->with('mensaje', 'Enlace agregado');
    }

    public function actualizar($id)
    {
        $enlace = $this->enlaces->find($id);
        if (!$enlace) {
            return redirect()->to(site_url('enlaces'))->with('error', 'Enlace no encontrado');
        }

        $db = \Config\Database::connect();
        $db->transStart();

        $data = [
            'titulo'     => trim((string)$this->request->getPost('titulo')),
            'url'        => trim((string)$this->request->getPost('url')),
            'visto'      => $this->request->getPost('visto') ? 1 : 0,
            'relevancia' => (int)$this->request->getPost('relevancia'),
            'fecha'      => $this->request->getPost('fecha') ?: date('Y-m-d'),
            'extra'      => $this->request->getPost('extra') ?: null,
            'titulo_ia'  => 0, // guardado a mano: el título ya es tuyo
        ];
        if (!$this->propuestasDisponibles()) unset($data['titulo_ia']);

        if (!$this->enlaces->update($id, $data)) {
            $db->transRollback();
            return redirect()->back()->withInput()->with('error', 'No se pudo actualizar: ' . json_encode($this->enlaces->errors()));
        }

        // Sync categorías
        $this->enlaceCategorias->where('item_id', $id)->delete();
        $categorias = $this->request->getPost('categorias') ?? [];
        foreach ($categorias as $cid) {
            $cid = (int)$cid;
            if ($cid > 0) {
                $this->enlaceCategorias->insert(['item_id' => $id, 'categoria_id' => $cid]);
            }
        }

        // Sync etiquetas
        // Sync etiquetas (por nombre, coma-separado)
        $this->enlaceEtiquetas->where('item_id', $id)->delete();

        $tagsString = trim((string)$this->request->getPost('etiquetas'));
        if ($tagsString !== '') {
            $nombres = array_values(array_unique(array_filter(array_map('trim', explode(',', $tagsString)))));
            foreach ($nombres as $nombre) {
                if ($nombre === '') continue;

                $tid = $this->getOrCreateEtiquetaId($nombre);
                if ($tid > 0) {
                    $ya = $this->enlaceEtiquetas
                        ->where(['item_id' => $id, 'etiqueta_id' => $tid])
                        ->first();
                    if (!$ya) {
                        $this->enlaceEtiquetas->insert(['item_id' => $id, 'etiqueta_id' => $tid]);
                    }
                }
            }
        }


        $db->transComplete();

        if ($db->transStatus() === false) {
            return redirect()->back()->withInput()->with('error', 'Fallo de transacción al actualizar.');
        }
        \App\Services\RedEnlacesIA::colocarAlTerminar((int) $id); // solo si aún no tenía ficha

        $volver = enl_volver((string) $this->request->getPost('volver')) ?: site_url('enlaces');
        return redirect()->to($volver)->with('mensaje', 'Enlace actualizado');
    }


    public function borrar($id)
    {
        $this->enlaces->delete($id);
        $volver = enl_volver((string) $this->request->getGet('volver')) ?: site_url('enlaces');
        return redirect()->to($volver)->with('mensaje', 'Enlace eliminado');
    }

    /**
     * AJAX (modo «Seleccionar» del listado): borra o archiva varios de una vez.
     * POST: accion = borrar | archivar, ids[].
     */
    public function varios()
    {
        $db     = \Config\Database::connect();
        $accion = (string) $this->request->getPost('accion');
        $ids    = array_values(array_unique(array_filter(
            array_map('intval', (array) ($this->request->getPost('ids') ?? [])),
            static fn($id) => $id > 0
        )));

        if (!$ids || !in_array($accion, ['borrar', 'archivar'], true)
            || ($accion === 'archivar' && !$this->archivadoDisponible($db))) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'No hay nada marcado.']);
        }

        if ($accion === 'archivar') {
            $db->table('enlaces_items')->whereIn('id', $ids)->where('archivado_at', null)
                ->update(['archivado_at' => date('Y-m-d H:i:s')]);

            return $this->response->setJSON(['ok' => true, 'hechos' => $db->affectedRows()]);
        }

        $db->transStart();
        // Lo que cuelga del enlace y no tiene clave foránea. `enlaces_repasos`
        // se queda: es el historial del que sale la racha.
        foreach (['enlaces_fichas', 'enlaces_grupo_items', 'enlaces_marcas', 'enlaces_propuestas'] as $tabla) {
            if ($db->tableExists($tabla)) {
                $db->table($tabla)->whereIn('item_id', $ids)->delete();
            }
        }
        $this->enlaceCategorias->whereIn('item_id', $ids)->delete();
        $this->enlaceEtiquetas->whereIn('item_id', $ids)->delete();
        $db->table('enlaces_items')->whereIn('id', $ids)->delete();
        $hechos = $db->affectedRows();
        $db->transComplete();

        if (!$db->transStatus()) {
            return $this->response->setStatusCode(500)->setJSON(['error' => 'No se ha podido borrar; no se ha tocado nada.']);
        }

        return $this->response->setJSON(['ok' => true, 'hechos' => $hechos]);
    }

    // CRUD simple de categorías/etiquetas
    public function categorias()
    {
        $categorias = $this->categorias->orderBy('nombre', 'ASC')->findAll();

        // Contar enlaces por categoría
        $db = \Config\Database::connect();
        $conteos = $db->table('enlaces_item_categorias')
            ->select('categoria_id, COUNT(*) as total')
            ->groupBy('categoria_id')
            ->get()->getResultArray();

        $conteoPorCategoria = [];
        foreach ($conteos as $c) {
            $conteoPorCategoria[$c['categoria_id']] = (int)$c['total'];
        }

        return view(enl_vista('enlaces/categorias'), [
            'categorias' => $categorias,
            'conteoPorCategoria' => $conteoPorCategoria,
            'conDescripcion'     => $db->fieldExists('descripcion', 'enlaces_categorias'),
        ]);
    }

    /** Descripción de una categoría (la lee la IA para saber qué va en ella). AJAX. */
    public function descripcionCategoria($id)
    {
        if (! $this->categorias->find((int) $id)) {
            return $this->response->setStatusCode(404)->setJSON(['ok' => false, 'error' => 'esa categoría ya no existe']);
        }
        $db = \Config\Database::connect();
        if (! $db->fieldExists('descripcion', 'enlaces_categorias')) {
            return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'error' => 'falta la migración: ejecuta php spark migrate']);
        }
        $texto = trim((string) $this->request->getPost('descripcion'));
        try {
            $db->table('enlaces_categorias')->where('id', (int) $id)
                ->update(['descripcion' => $texto === '' ? null : mb_substr($texto, 0, 1000), 'updated_at' => date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            log_message('error', 'Enlaces::descripcionCategoria: {m}', ['m' => $e->getMessage()]);

            return $this->response->setStatusCode(500)->setJSON(['ok' => false, 'error' => $e->getMessage()]);
        }

        return $this->response->setJSON(['ok' => true]);
    }


    public function guardarCategoria()
    {
        $nombre = trim((string)$this->request->getPost('nombre'));
        if ($nombre !== '') {
            $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $nombre));
            if (!$this->categorias->where('slug', $slug)->first()) {
                $this->categorias->insert(['nombre' => $nombre, 'slug' => $slug]);
            }
        }
        return redirect()->back();
    }

    public function borrarCategoria($id)
    {
        $this->categorias->delete($id);
        return redirect()->back();
    }

    public function etiquetas()
    {
        $db = \Config\Database::connect();

        $conteos = [];
        foreach (
            $db->table('enlaces_item_etiquetas')->select('etiqueta_id, COUNT(*) total')
               ->groupBy('etiqueta_id')->get()->getResultArray() as $r
        ) {
            $conteos[(int) $r['etiqueta_id']] = (int) $r['total'];
        }

        $etiquetas = $this->etiquetas->findAll();
        foreach ($etiquetas as &$t) {
            $t['uso'] = $conteos[(int) $t['id']] ?? 0;
        }
        unset($t);

        // Las de menos uso primero: son las que hay que fusionar o quitar.
        usort($etiquetas, static fn($a, $b) => [$a['uso'], mb_strtolower($a['nombre'])] <=> [$b['uso'], mb_strtolower($b['nombre'])]);

        return view(enl_vista('enlaces/etiquetas'), [
            'etiquetas' => $etiquetas,
            'sinUso'    => count(array_filter($etiquetas, static fn($t) => $t['uso'] === 0)),
            'unaVez'    => count(array_filter($etiquetas, static fn($t) => $t['uso'] === 1)),
        ]);
    }

    public function guardarEtiqueta()
    {
        $nombre = trim((string)$this->request->getPost('nombre'));
        if ($nombre !== '') {
            // reutiliza helper robusto para no chocar con índice único en 'nombre' o 'slug'
            $this->getOrCreateEtiquetaId($nombre);
        }
        return redirect()->back();
    }

    /**
     * Renombra una etiqueta. Si el nombre nuevo ya lo tiene OTRA etiqueta
     * (mismo nombre o mismo slug), no crea un duplicado: fusiona esta en
     * aquella (mueve sus enlaces y la borra).
     */
    public function renombrarEtiqueta($id)
    {
        $etq = $this->etiquetas->find($id);
        if (!$etq) {
            return redirect()->back()->with('error', 'Esa etiqueta no existe.');
        }

        $nombre = trim((string) $this->request->getPost('nombre'));
        if ($nombre === '') {
            return redirect()->back()->with('error', 'El nombre no puede quedar vacío.');
        }

        $slug  = $this->slugify($nombre);
        $otra  = $this->etiquetas
            ->where('id !=', $id)
            ->groupStart()->where('slug', $slug)->orWhere('nombre', $nombre)->groupEnd()
            ->first();

        if ($otra) {
            $movidos = $this->fusionar([(int) $id], (int) $otra['id']);
            return redirect()->back()->with('mensaje', "«{$etq['nombre']}» fusionada en «{$otra['nombre']}» ({$movidos} enlace(s)).");
        }

        $this->etiquetas->update($id, ['nombre' => $nombre, 'slug' => $slug]);
        return redirect()->back()->with('mensaje', 'Etiqueta renombrada.');
    }

    /**
     * Fusiona varias etiquetas en una: reasigna sus enlaces a la de destino
     * (sin duplicar filas) y borra las de origen.
     */
    public function fusionarEtiquetas()
    {
        $destino = (int) $this->request->getPost('destino');
        $origen  = array_values(array_unique(array_filter(
            array_map('intval', (array) $this->request->getPost('origen')),
            static fn($i) => $i > 0
        )));
        $origen  = array_values(array_diff($origen, [$destino]));

        if (!$destino || !$this->etiquetas->find($destino)) {
            return redirect()->back()->with('error', 'Elige una etiqueta de destino válida.');
        }
        if ($origen === []) {
            return redirect()->back()->with('error', 'No hay etiquetas que fusionar.');
        }

        $destNombre = $this->etiquetas->find($destino)['nombre'];
        $movidos    = $this->fusionar($origen, $destino);

        return redirect()->back()->with(
            'mensaje',
            count($origen) . ' etiqueta(s) fusionadas en «' . $destNombre . '» (' . $movidos . ' enlace(s) reasignados).'
        );
    }

    /**
     * Núcleo de la fusión, reutilizado por renombrar. Devuelve cuántas
     * relaciones enlace-etiqueta se han reasignado de verdad.
     *
     * @param list<int> $origen ids de etiqueta a absorber
     */
    private function fusionar(array $origen, int $destino): int
    {
        $db = \Config\Database::connect();
        $db->transStart();

        // Enlaces que ya tienen la de destino: sus filas de origen se borran
        // sin reasignar (evita chocar con el índice único item+etiqueta).
        $yaTienenDestino = array_column(
            $db->table('enlaces_item_etiquetas')->select('item_id')
               ->where('etiqueta_id', $destino)->get()->getResultArray(),
            'item_id'
        );

        $relQuery = $db->table('enlaces_item_etiquetas')->whereIn('etiqueta_id', $origen);
        if ($yaTienenDestino !== []) {
            $relQuery->whereNotIn('item_id', $yaTienenDestino);
        }
        $relQuery->set('etiqueta_id', $destino)->update();
        $movidos = $db->affectedRows();

        // Lo que quede de origen (los duplicados que no se movieron) fuera.
        $db->table('enlaces_item_etiquetas')->whereIn('etiqueta_id', $origen)->delete();
        $this->etiquetas->whereIn('id', $origen)->delete();

        $db->transComplete();

        return max(0, (int) $movidos);
    }

    public function borrarEtiqueta($id)
    {
        $this->enlaceEtiquetas->where('etiqueta_id', $id)->delete();
        $this->etiquetas->delete($id);
        return redirect()->back();
    }

    /** Borra de golpe todas las etiquetas que no está usando ningún enlace. */
    public function borrarEtiquetasSinUso()
    {
        $db = \Config\Database::connect();

        $usadas = array_column(
            $db->table('enlaces_item_etiquetas')->select('etiqueta_id')->distinct()->get()->getResultArray(),
            'etiqueta_id'
        );

        $q = $db->table('enlaces_etiquetas');
        $q = $usadas !== [] ? $q->whereNotIn('id', $usadas) : $q->where('id >', 0);
        $q->delete();
        $borradas = $db->affectedRows();

        return redirect()->back()->with('mensaje', $borradas . ' etiqueta(s) sin uso borradas.');
    }

    // API pequeña para marcar visto toggle
    public function toggleVisto($id)
    {
        $enlace = $this->enlaces->find($id);
        if (!$enlace) return $this->response->setStatusCode(404);
        $this->enlaces->update($id, ['visto' => $enlace['visto'] ? 0 : 1]);
        return $this->response->setJSON(['ok' => true, 'visto' => !$enlace['visto']]);
    }




    public function pagina($itemId)
    {
        $item = $this->enlaces->find($itemId);
        if (!$item) throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        $bloquesModel = new EnlacesItemBloquesModel();
        $bloques = $bloquesModel->where('item_id', $itemId)
            ->orderBy('orden', 'ASC')->findAll();

        // categorías/etiquetas para cabecera (chips)
        $db = \Config\Database::connect();
        $cats = $db->table('enlaces_item_categorias eic')
            ->select('c.id, c.nombre, c.slug')
            ->join('enlaces_categorias c', 'c.id=eic.categoria_id')
            ->where('eic.item_id', $itemId)->get()->getResultArray();
        $tags = $db->table('enlaces_item_etiquetas eie')
            ->select('t.id, t.nombre, t.slug')
            ->join('enlaces_etiquetas t', 't.id=eie.etiqueta_id')
            ->where('eie.item_id', $itemId)->get()->getResultArray();

        $hilo = (new \App\Libraries\RedEnlaces())->hilo((int) $itemId); // null si está archivado o no hay Descubre

        return view(enl_vista('enlaces/pagina'), compact('item', 'bloques', 'cats', 'tags', 'hilo'));
    }

    public function guardarDoc($itemId)
    {
        $item = $this->enlaces->find($itemId);
        if (!$item) return redirect()->back()->with('error', 'Enlace no encontrado');

        // HTML del editor (permitimos HTML tal cual)
        $html = $this->request->getPost('contenido_html') ?? '';

        // Guardamos en el campo 'extra' del item
        if (!$this->enlaces->update($itemId, ['extra' => $html])) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar el documento');
        }
        return redirect()->back()->with('mensaje', 'Página guardada');
    }

    /**
     * Endpoint de subida de imágenes para el editor (TinyMCE/CKEditor).
     * Acepta 'file' (TinyMCE) o 'upload' (CKEditor). Devuelve JSON.
     */
    public function editorUpload($itemId)
    {
        // Validación mínima del item
        $item = $this->enlaces->find($itemId);
        if (!$item) {
            return $this->response->setJSON(['error' => 'Item no encontrado'])->setStatusCode(404);
        }

        // Archivo puede venir como 'file' (TinyMCE) o 'upload' (CKEditor)
        $file = $this->request->getFile('file') ?? $this->request->getFile('upload');
        if (!$file || !$file->isValid()) {
            return $this->response->setJSON(['error' => 'Archivo inválido'])->setStatusCode(400);
        }

        $mime = $file->getMimeType() ?? '';
        $size = $file->getSize();
        $max  = 8 * 1024 * 1024; // 8MB

        if (!str_starts_with($mime, 'image/')) {
            return $this->response->setJSON(['error' => 'Solo imágenes'])->setStatusCode(415);
        }
        if ($size > $max) {
            return $this->response->setJSON(['error' => 'Imagen > 8MB'])->setStatusCode(413);
        }

        // Guardamos en public/uploads/enlaces
        $publicDir = FCPATH . 'uploads/enlaces';
        if (!is_dir($publicDir)) @mkdir($publicDir, 0775, true);

        $newName = $file->getRandomName();
        if (!$file->move($publicDir, $newName)) {
            return $this->response->setJSON(['error' => 'No se pudo mover el archivo'])->setStatusCode(500);
        }
        $absUrl = base_url('uploads/enlaces/' . $newName);

        // TinyMCE espera { location: 'url' }
        // CKEditor5 (simple upload) acepta { url: '...' }
        return $this->response->setJSON([
            'location' => $absUrl, // TinyMCE
            'url'      => $absUrl  // CKEditor
        ]);
    }

    public function importarForm()
    {
        return view(enl_vista('enlaces/importar'), [
            'ultima'    => $this->ultimaImportacion(),
            'faltaInfo' => (new \App\Services\EnlacesInfoService())->faltan(),
            'faltan'    => (new \App\Services\EnlacesPropuestas())->faltan(), // lo nuevo, preparándose solo
        ]);
    }

    /**
     * Hasta dónde se importó de Telegram. `hasta` (fecha del último mensaje) solo
     * se sabe desde que se apunta en `enlaces_importaciones`; para lo anterior se
     * da como pista el `dia` de la última tanda grande de altas.
     *
     * @return array{hasta: ?string, dia: string}|null
     */
    private function ultimaImportacion(): ?array
    {
        $db = db_connect();
        if ($db->tableExists('enlaces_importaciones')) {
            $hasta = $db->table('enlaces_importaciones')->selectMax('hasta')->get()->getRow()->hasta;
            if ($hasta) {
                return ['hasta' => $hasta, 'dia' => substr($hasta, 0, 10)];
            }
        }
        $dia = $db->query('SELECT DATE(created_at) AS dia FROM enlaces_items GROUP BY dia HAVING COUNT(*) >= 5 ORDER BY dia DESC LIMIT 1')->getRow()?->dia;

        return $dia ? ['hasta' => null, 'dia' => $dia] : null;
    }

    /** Fecha y hora de un mensaje del HTML de Telegram (Y-m-d H:i:s), o null. */
    private function fechaMensaje(\DOMXPath $xp, \DOMNode $mensaje): ?string
    {
        $titulo = $xp->evaluate('string(.//div[contains(@class,"date")]/@title)', $mensaje);

        return preg_match('/(\d{2})\.(\d{2})\.(\d{4}) (\d{2}:\d{2}:\d{2})/', $titulo, $m) ? "$m[3]-$m[2]-$m[1] $m[4]" : null;
    }

    public function importarUpload()
    {
        $dryRun = (bool) $this->request->getPost('dry_run');
        $archivos = $this->request->getFiles()['html_file'] ?? [];
        $archivos = is_array($archivos) ? $archivos : [$archivos];

        // Telegram parte los chats largos en messages.html, messages2.html…: se
        // leen todos juntos y se ordenan por la fecha de su primer mensaje.
        $errors = $documentos = [];
        foreach ($archivos as $file) {
            if (!$file->isValid()) {
                $errors[] = 'Archivo no válido.';
                continue;
            }
            if (!in_array(strtolower($file->getClientExtension()), ['html', 'htm'], true)) {
                $errors[] = $file->getClientName() . ': debe ser un archivo .html o .htm';
                continue;
            }
            $html = file_get_contents($file->getTempName());
            if ($html === false) {
                $errors[] = 'No se pudo leer ' . $file->getClientName();
                continue;
            }
            $html = preg_replace('/^\xEF\xBB\xBF/', '', $html); // BOM

            libxml_use_internal_errors(true);
            $dom = new \DOMDocument();
            $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_clear_errors();
            $xp = new \DOMXPath($dom);
            $primero = $xp->query('//div[contains(@class,"message default")]')->item(0);
            $documentos[] = [$primero ? (string) $this->fechaMensaje($xp, $primero) : '', $xp];
        }
        if (!$documentos && !$errors) {
            $errors[] = 'Elige un archivo.';
        }
        if ($errors) {
            return redirect()->back()->with('errors', $errors)->withInput();
        }
        usort($documentos, static fn ($a, $b) => $a[0] <=> $b[0]);
        $documentos = array_column($documentos, 1);

        // Lo anterior al último mensaje importado se salta (salvo que se pida):
        // así no vuelven los enlaces que ya pasaron por aquí y se borraron.
        $corte      = $this->request->getPost('todo') ? null : ($this->ultimaImportacion()['hasta'] ?? null);
        $anteriores = 0;
        $desde      = $hasta = null;

        // Contadores
        $found       = 0;
        $inserted    = 0;
        $duplicates  = 0;
        $errorsCount = 0;
        $imagesSkipped = 0;
        $collected   = [];

        // DB
        $db           = db_connect();
        $enlacesTable = $db->table('enlaces_items'); // tabla correcta

        // Solo para mensajes sin fecha legible
        $fechaImport = date('Y-m-d');

        // Recorremos solo mensajes normales, en el orden del chat
        $mensajes = [];
        foreach ($documentos as $xp) {
            foreach ($xp->query('//div[contains(@class,"history")]/*') as $node) {
                $mensajes[] = [$xp, $node];
            }
        }
        foreach ($mensajes as [$xp, $node]) {
            $class = $node->attributes->getNamedItem('class')?->nodeValue ?? '';
            if (strpos($class, 'message default') === false) {
                continue;
            }

            // Fecha del mensaje: <div class="pull_right date details" title="14.01.2026 19:41:28 UTC+01:00">
            $momento = $this->fechaMensaje($xp, $node);
            if ($momento !== null) {
                if ($corte !== null && $momento <= $corte) {
                    $anteriores++;
                    continue;
                }
                $desde = $desde === null ? $momento : min($desde, $momento);
                $hasta = $hasta === null ? $momento : max($hasta, $momento);
            }

            // 1) Selector principal (enlaces dentro de .text)
            $aNodes = $xp->query('.//div[contains(@class,"text")]//a[@href]', $node);

            // 2) Fallback si el export no tiene .text
            if (!$aNodes || $aNodes->length === 0) {
                $aNodes = $xp->query('.//a[@href]', $node);
            }

            foreach ($aNodes as $a) {
                if (!($a instanceof \DOMElement) || !$a->hasAttribute('href')) continue;

                $url = trim($a->getAttribute('href'));
                if ($url === '') continue;

                $url = $this->limpiarUrl($url);
                $fecha = $momento !== null ? substr($momento, 0, 10) : $fechaImport;

                // ⛔️ Saltar si es imagen por extensión
                if ($this->esImagenUrl($url)) {
                    $imagesSkipped++;
                    $collected[] = ['url' => $url, 'estado' => 'omitido (imagen)', 'fecha' => $fecha];
                    continue;
                }

                $found++;

                // Duplicados
                $exists = $enlacesTable->select('id')->where('url', $url)->get(1)->getRowArray();
                if ($exists) {
                    $duplicates++;
                    $collected[] = ['url' => $url, 'estado' => 'duplicado', 'fecha' => $fecha];
                    continue;
                }

                if ($dryRun) {
                    $collected[] = ['url' => $url, 'estado' => 'simulado', 'fecha' => $fecha];
                    continue;
                }

                // ⚠️ Inserción mínima para evitar errores por columnas NOT NULL que desconozcamos
                $data = [
                    'url'   => $url,
                    'fecha' => $fecha,
                ];

                $ok = $enlacesTable->insert($data);

                if ($ok === false) {
                    // Capturar error real de la DB
                    $dbErr = $db->error(); // ['code'=>..., 'message'=>...]
                    $errorsCount++;
                    $collected[] = [
                        'url'    => $url,
                        'estado' => 'error DB: ' . ($dbErr['code'] ?? '-') . ' ' . ($dbErr['message'] ?? 'desconocido'),
                        'fecha'  => $fecha
                    ];
                    // Log para ver en writable/logs
                    log_message('error', 'Import enlaces_items falló: {url} :: {code} {msg}', [
                        'url'  => $url,
                        'code' => $dbErr['code'] ?? '-',
                        'msg'  => $dbErr['message'] ?? 'desconocido',
                    ]);
                    continue;
                }

                $inserted++;
                $collected[] = ['url' => $url, 'estado' => 'insertado', 'fecha' => $fecha];
            }
        }

        // Solo si entró todo: con errores, la próxima vez hay que poder repetir. Y no
        // con «todo»: puede ser otro chat, y su fecha taparía mensajes del habitual.
        if (!$dryRun && !$this->request->getPost('todo') && $hasta !== null && $errorsCount === 0 && $db->tableExists('enlaces_importaciones')) {
            $db->table('enlaces_importaciones')->insert([
                'desde' => $desde, 'hasta' => $hasta, 'insertados' => $inserted, 'duplicados' => $duplicates, 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        // Mensaje + preview (sin perder el flashdata)
        $msg = 'Detectados: ' . $found .
            ' · Insertados: ' . $inserted .
            ' · Duplicados: ' . $duplicates .
            ' · Imágenes omitidas: ' . $imagesSkipped .
            ($anteriores ? ' · Mensajes ya importados: ' . $anteriores : '') .
            ' · Errores: ' . $errorsCount .
            ($dryRun ? ' · (Simulación: no se guardó nada)' : '');

        $preview     = array_slice($collected, 0, 50);
        $htmlPreview = '';
        if ($preview) {
            $htmlPreview .= '<div class="mt-3"><div class="table-responsive"><table class="table table-sm table-striped">';
            $htmlPreview .= '<thead><tr><th>URL</th><th>Fecha</th><th>Estado</th></tr></thead><tbody>';
            foreach ($preview as $row) {
                $htmlPreview .= '<tr>';
                $htmlPreview .= '<td class="text-break"><a href="' . esc($row['url']) . '" target="_blank">' . esc($row['url']) . '</a></td>';
                $htmlPreview .= '<td>' . esc($row['fecha']) . '</td>';
                $htmlPreview .= '<td>' . esc($row['estado']) . '</td>';
                $htmlPreview .= '</tr>';
            }
            $htmlPreview .= '</tbody></table></div>';
            if (count($collected) > 50) {
                $htmlPreview .= '<div class="text-muted small">Mostrando 50 de ' . count($collected) . ' filas…</div>';
            }
            $htmlPreview .= '</div>';
        }

        // Seteamos una sola vez (evita getFlashdata() intermedio que la borre)
        session()->setFlashdata('msg', $msg . $htmlPreview);

        return redirect()->to(site_url('enlaces/importar'));
    }

    /**
     * Limpia parámetros de tracking comunes y normaliza la URL
     */
    private function limpiarUrl(string $url): string
    {
        return \App\Services\EnlacesEntrada::limpiarUrl($url);
    }

    // --- REPASO DIARIO: una tarjeta al azar, una decisión, racha ---

    /** Cada cuántas tarjetas del día se propone parar (sin culpa, se puede seguir). */
    private const REPASO_PAUSA_CADA = 10;

    /** Días que tarda en volver a salir un enlace mandado a "Luego". */
    private const REPASO_LUEGO_DIAS = 7;

    /** Veces que un enlace puede ir a "Luego"; a partir de ahí hay que decidir. */
    private const REPASO_MAX_LUEGO = 2;

    private const REPASO_ACCIONES = ['visto', 'fuera', 'luego'];

    /** Tarjetas por tanda: la primera es la que toca, el resto se ven atenuadas debajo. */
    private const REPASO_TANDA = 5;

    /** Clave de sesión con la tanda en curso: recargar no baraja otra. */
    private const REPASO_SESION = 'enl_repaso';

    public function repaso()
    {
        $db  = \Config\Database::connect();
        $cat = (int) $this->request->getGet('cat');

        if (!$db->tableExists('enlaces_repasos') || !$this->archivadoDisponible($db)) {
            return view(enl_vista('enlaces/repaso'), ['sinMigrar' => true]);
        }

        // ?ver=ID: al volver de editar, la misma tarjeta otra vez delante
        // (si se borró o se archivó, se sigue con la cola normal).
        $cola = $this->repasoCola($db, $cat);
        $ver  = (int) $this->request->getGet('ver');
        if ($ver > 0 && $db->table('enlaces_items')->where('id', $ver)->where('archivado_at', null)->countAllResults() > 0) {
            $cola = array_values(array_unique(array_merge([$ver], $cola)));
        }

        return view(enl_vista('enlaces/repaso'), [
            'sinMigrar'  => false,
            'cat'        => $cat,
            'categorias' => $this->repasoCategorias($db, $cat),
            'stats'      => $this->repasoStats($db),
            'tarjeta'    => $this->repasoTarjeta($db, $cola, $cat),
        ]);
    }

    /**
     * AJAX: aplica la decisión sobre la tarjeta y devuelve la siguiente.
     * Si viene `estrellas` (0–5, opcional), se guarda como relevancia con
     * cualquier decisión.
     *   visto → "Me lo quedo" (visto=1) · fuera → archivado (nunca se borra)
     *   luego → vuelve en N días
     */
    public function repasoAccion($id)
    {
        $id     = (int) $id;
        $accion = (string) $this->request->getPost('accion');
        $cat    = (int) $this->request->getPost('cat');
        $db     = \Config\Database::connect();
        $estrellas = $this->request->getPost('estrellas');
        $estrellas = ($estrellas === null || $estrellas === '') ? null : max(0, min(5, (int) $estrellas));

        if (!in_array($accion, self::REPASO_ACCIONES, true)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'Acción no válida']);
        }
        $item = $db->table('enlaces_items')->where('id', $id)->get()->getRowArray();
        if (!$item) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Enlace no encontrado']);
        }
        if ($accion === 'luego' && $this->repasoVecesLuego($db, $id) >= self::REPASO_MAX_LUEGO) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Este ya se ha pospuesto bastante: toca decidir']);
        }

        $ahora = date('Y-m-d H:i:s');
        $fila  = ['item_id' => $id, 'accion' => $accion, 'created_at' => $ahora];

        $db->transStart();
        if ($estrellas !== null && $estrellas !== (int) $item['relevancia']) {
            $fila['relevancia_antes'] = $item['relevancia'];
            $db->table('enlaces_items')->where('id', $id)->update(['relevancia' => $estrellas]);
        }
        switch ($accion) {
            case 'visto':
                $db->table('enlaces_items')->where('id', $id)->update(['visto' => 1]);
                break;
            case 'fuera':
                $db->table('enlaces_items')->where('id', $id)->update(['archivado_at' => $ahora]);
                break;
            case 'luego':
                $fila['volver_en'] = date('Y-m-d', strtotime('+' . self::REPASO_LUEGO_DIAS . ' days'));
                break;
        }
        $db->table('enlaces_repasos')->insert($fila);
        $repasoId = (int) $db->insertID();
        $db->transComplete();

        // No se toca la tanda: el decidido deja de estar pendiente y repasoCola() lo quita solo.
        return $this->repasoRespuesta($db, $cat, $repasoId, $accion);
    }

    /** AJAX: deshace una decisión del repaso y vuelve a poner esa tarjeta delante. */
    public function repasoDeshacer($repasoId)
    {
        $db  = \Config\Database::connect();
        $cat = (int) $this->request->getPost('cat');
        $r   = $db->table('enlaces_repasos')->where('id', (int) $repasoId)->get()->getRowArray();
        if (!$r) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Nada que deshacer']);
        }

        $db->transStart();
        $revertir = [];
        if ($r['relevancia_antes'] !== null) $revertir['relevancia']   = $r['relevancia_antes'];
        if ($r['accion'] === 'visto')        $revertir['visto']        = 0;
        if ($r['accion'] === 'fuera')        $revertir['archivado_at'] = null;
        if ($revertir) {
            $db->table('enlaces_items')->where('id', $r['item_id'])->update($revertir);
        }
        $db->table('enlaces_repasos')->where('id', $r['id'])->delete();
        $db->transComplete();

        // Vuelve delante de la tanda (si era la última, desplaza a una de la nueva).
        $actual = session()->get(self::REPASO_SESION);
        $ids    = is_array($actual) && (int) ($actual['cat'] ?? -1) === $cat ? array_map('intval', $actual['ids'] ?? []) : [];
        $ids    = array_slice(array_values(array_unique(array_merge([(int) $r['item_id']], $ids))), 0, self::REPASO_TANDA);
        session()->set(self::REPASO_SESION, ['ids' => $ids, 'cat' => $cat]);

        return $this->repasoRespuesta($db, $cat);
    }

    /** AJAX (listado): saca un enlace del archivo. */
    public function desarchivar($id)
    {
        \Config\Database::connect()->table('enlaces_items')
            ->where('id', (int) $id)->update(['archivado_at' => null]);

        return $this->response->setJSON(['ok' => true]);
    }

    private function repasoRespuesta($db, int $cat, ?int $repasoId = null, ?string $accion = null)
    {
        $stats = $this->repasoStats($db);

        return $this->response->setJSON([
            'tarjeta'  => view(enl_vista('enlaces/_repaso_tarjeta'), ['tarjeta' => $this->repasoTarjeta($db, $this->repasoCola($db, $cat), $cat)]),
            'stats'    => view(enl_vista('enlaces/_repaso_stats'), ['stats' => $stats]),
            'deshacer' => $repasoId,
            'accion'   => $accion,
            'hoy'      => $stats['hoy'],
            // Cada N tarjetas del día, propuesta de parar. Solo tras decidir, no al deshacer.
            'pausa'    => $accion !== null && $stats['hoy'] > 0 && $stats['hoy'] % self::REPASO_PAUSA_CADA === 0,
        ]);
    }

    /**
     * Enlaces por repasar: sin ver, sin archivar y sin ninguna decisión que
     * no sea "Luego". Con $soloDisponibles, quita además los pospuestos que
     * aún no han vuelto.
     */
    private function repasoPendientes($db, int $cat = 0, bool $soloDisponibles = true)
    {
        $b = $db->table('enlaces_items e')
            ->where('e.visto', 0)
            ->where('e.archivado_at IS NULL', null, false)
            ->where("NOT EXISTS (SELECT 1 FROM enlaces_repasos r WHERE r.item_id = e.id AND r.accion <> 'luego')", null, false);

        if ($soloDisponibles) {
            $b->where("NOT EXISTS (SELECT 1 FROM enlaces_repasos r WHERE r.item_id = e.id AND r.accion = 'luego' AND r.volver_en > "
                . $db->escape(date('Y-m-d')) . ')', null, false);
        }
        if ($cat > 0) {
            $b->where('EXISTS (SELECT 1 FROM enlaces_item_categorias ic WHERE ic.item_id = e.id AND ic.categoria_id = ' . $cat . ')', null, false);
        }

        return $b;
    }

    /**
     * Tanda en curso: hasta REPASO_TANDA ids, el primero es la tarjeta que toca.
     * Se guarda en sesión para que recargar no baraje otra; las que ya no valen
     * (decididas, pospuestas) se caen, y cuando no queda ninguna sale una tanda
     * nueva al azar — primero las nunca vistas, luego las que vuelven de "Luego".
     *
     * @return int[]
     */
    private function repasoCola($db, int $cat): array
    {
        $actual = session()->get(self::REPASO_SESION);
        $ids    = [];
        if (is_array($actual) && (int) ($actual['cat'] ?? -1) === $cat && !empty($actual['ids'])) {
            $ids = array_map('intval', $actual['ids']);
            $validos = array_map('intval', array_column(
                $this->repasoPendientes($db, $cat)->select('e.id')->whereIn('e.id', $ids)->get()->getResultArray(),
                'id'
            ));
            $ids = array_values(array_intersect($ids, $validos));
        }

        if (!$ids) {
            $ids = array_map('intval', array_column(
                $this->repasoPendientes($db, $cat)
                    ->select('e.id')
                    ->orderBy('EXISTS (SELECT 1 FROM enlaces_repasos r WHERE r.item_id = e.id) ASC, RAND()', '', false)
                    ->get(self::REPASO_TANDA)->getResultArray(),
                'id'
            ));
        }

        if (!$ids) {
            session()->remove(self::REPASO_SESION);
            return [];
        }
        session()->set(self::REPASO_SESION, ['ids' => $ids, 'cat' => $cat]);

        return $ids;
    }

    /** Datos para pintar una tarjeta (o el estado vacío si no hay). */
    private function repasoTarjeta($db, array $cola, int $cat): array
    {
        $id = $cola[0] ?? null;
        $catNombre = $cat > 0
            ? $db->table('enlaces_categorias')->select('nombre')->where('id', $cat)->get()->getRow('nombre')
            : null;

        $data = ['item' => null, 'cats' => [], 'puedeLuego' => true, 'cat' => $cat, 'catNombre' => $catNombre, 'siguientes' => []];
        if ($id === null) {
            return $data;
        }

        $data['item'] = $db->table('enlaces_items')->where('id', $id)->get()->getRowArray();
        $data['cats'] = $db->table('enlaces_item_categorias ic')
            ->select('c.id, c.nombre')
            ->join('enlaces_categorias c', 'c.id = ic.categoria_id')
            ->where('ic.item_id', $id)
            ->orderBy('c.nombre')
            ->get()->getResultArray();
        $data['puedeLuego'] = $this->repasoVecesLuego($db, $id) < self::REPASO_MAX_LUEGO;

        // El resto de la tanda, en el mismo orden, solo para verlas venir.
        $resto = array_slice($cola, 1);
        if ($resto) {
            $filas = array_column(
                $db->table('enlaces_items')->select('id, url, titulo')->whereIn('id', $resto)->get()->getResultArray(),
                null,
                'id'
            );
            foreach ($resto as $r) {
                if (isset($filas[$r])) $data['siguientes'][] = $filas[$r];
            }
        }

        return $data;
    }

    private function repasoVecesLuego($db, int $id): int
    {
        return $db->table('enlaces_repasos')->where('item_id', $id)->where('accion', 'luego')->countAllResults();
    }

    /** Categorías con enlaces por repasar (las que tienen 0 no salen, salvo la elegida). */
    private function repasoCategorias($db, int $cat): array
    {
        $rows = $this->repasoPendientes($db, 0, false)
            ->select('c.id, c.nombre, COUNT(*) AS total')
            ->join('enlaces_item_categorias ic', 'ic.item_id = e.id')
            ->join('enlaces_categorias c', 'c.id = ic.categoria_id')
            ->groupBy('c.id, c.nombre')
            ->orderBy('total', 'DESC')
            ->orderBy('c.nombre', 'ASC')
            ->get()->getResultArray();

        if ($cat > 0 && !in_array($cat, array_map('intval', array_column($rows, 'id')), true)) {
            $nombre = $db->table('enlaces_categorias')->select('nombre')->where('id', $cat)->get()->getRow('nombre');
            if ($nombre !== null) {
                $rows[] = ['id' => $cat, 'nombre' => $nombre, 'total' => 0];
            }
        }

        return $rows;
    }

    /**
     * Hoy, racha, récord y días totales, todo derivado de `enlaces_repasos`.
     * La racha cuenta días seguidos con al menos una decisión; si hoy aún no
     * hay ninguna, sigue viva la de ayer (se pierde al acabar el día, no antes).
     */
    private function repasoStats($db): array
    {
        $porDia = $db->query('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM enlaces_repasos GROUP BY DATE(created_at) ORDER BY d ASC')
            ->getResultArray();
        $dias = array_column($porDia, 'n', 'd');

        $hoyStr = date('Y-m-d');
        $hoy    = (int) ($dias[$hoyStr] ?? 0);

        $racha = 0;
        $d = $hoy > 0 ? $hoyStr : date('Y-m-d', strtotime('-1 day'));
        while (isset($dias[$d])) {
            $racha++;
            $d = date('Y-m-d', strtotime($d . ' -1 day'));
        }

        $record = 0;
        $tramo  = 0;
        $previo = null;
        foreach (array_keys($dias) as $dia) {
            $tramo  = ($previo !== null && $dia === date('Y-m-d', strtotime($previo . ' +1 day'))) ? $tramo + 1 : 1;
            $record = max($record, $tramo);
            $previo = $dia;
        }

        $repasados = (int) $db->table('enlaces_repasos')
            ->select('COUNT(DISTINCT item_id) AS c', false)
            ->where('accion <>', 'luego')
            ->get()->getRow('c');

        return [
            'hoy'         => $hoy,
            'racha'       => $racha,
            'rachaHoy'    => $hoy > 0,
            'record'      => $record,
            'diasTotales' => count($dias),
            'repasados'   => $repasados,
            'porRepasar'  => $this->repasoPendientes($db, 0, false)->countAllResults(),
        ];
    }

    // --- REVISIÓN DE ENLACES SIN TÍTULO ---

    /**
     * Dashboard rápido: cuántos pendientes y botón para empezar/continuar.
     */
    public function revision()
    {
        $db = \Config\Database::connect();
        $pendientes = $db->table('enlaces_items')
            ->selectCount('id', 'c')->where($this->sinConfirmarSql(), null, false)
            ->get()->getRow('c');

        $prop = new \App\Services\EnlacesPropuestas();

        return view(enl_vista('enlaces/revision'), [
            'pendientes'    => (int)$pendientes,
            'provisionales' => $prop->provisionales(),
            'rehacer'       => $prop->paraRehacer(),
            'faltan'        => $prop->faltan(),
        ]);
    }

    /**
     * Carga un item a revisar. Si no se pasa ID, coge el primer pendiente.
     */
    public function revisionItem($id = null)
    {
        $db = \Config\Database::connect();
        if ($id === null) {
            $row = $db->table('enlaces_items')
                ->select('*')
                ->where($this->sinConfirmarSql(), null, false)
                ->orderBy('id', 'ASC')
                ->get(1)->getRowArray();
            if (!$row) {
                return redirect()->to(site_url('enlaces/revision'))
                    ->with('msg', 'No hay enlaces pendientes 🎉');
            }
            $id = $row['id'];
        }

        $item = $this->enlaces->find($id);
        if (!$item) {
            return redirect()->to(site_url('enlaces/revision'))
                ->with('msg', 'Enlace no encontrado');
        }

        // Calcular siguiente pendiente (por si el usuario guarda/borrra/salta)
        $nextId = $this->revisionSiguienteId($id);

        // Cargar listas para rellenar rápido si quieres (opcionales)
        $categorias = $this->categorias->orderBy('nombre', 'ASC')->findAll();
        $etiquetas  = $this->etiquetas->orderBy('nombre', 'ASC')->findAll();

        // Lo que ya tiene (p. ej. lo que puso la IA), para que el formulario salga relleno
        $itemCats = array_map('intval', array_column($this->enlaceCategorias->where('item_id', $id)->findAll(), 'categoria_id'));
        $itemTags = implode(', ', array_column($db->table('enlaces_item_etiquetas it')->select('t.nombre')
            ->join('enlaces_etiquetas t', 't.id = it.etiqueta_id')->where('it.item_id', (int) $id)->orderBy('t.nombre')
            ->get()->getResultArray(), 'nombre'));

        return view(enl_vista('enlaces/revision_item'), compact('item', 'nextId', 'categorias', 'etiquetas', 'itemCats', 'itemTags'));
    }

    /**
     * AJAX: propone etiquetas y categoría con IA para un enlace a partir de lo que hay
     * escrito en el formulario (título, URL, categorías marcadas y notas).
     * Pasa también las etiquetas más usadas para que reutilice las que ya
     * existen en vez de crear variantes. La categoría solo se propone si no
     * hay ninguna marcada, y siempre entre las que existen. No guarda nada.
     */
    public function sugerirEtiquetas()
    {
        $titulo = trim((string) $this->request->getPost('titulo'));
        $url    = trim((string) $this->request->getPost('url'));
        $notas  = trim((string) $this->request->getPost('notas'));
        if ($titulo === '' && $notas === '') {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Escribe antes un título o una nota.']);
        }

        $catIds = array_filter(array_map('intval', (array) $this->request->getPost('categorias')));
        $cats   = $catIds ? array_column($this->categorias->whereIn('id', $catIds)->findAll(), 'nombre') : [];

        $existentes = array_column(
            \Config\Database::connect()->table('enlaces_item_etiquetas eie')
                ->select('t.nombre, COUNT(*) AS uso')
                ->join('enlaces_etiquetas t', 't.id = eie.etiqueta_id')
                ->groupBy('t.id, t.nombre')
                ->having('uso >', 1)
                ->orderBy('uso', 'DESC')
                ->limit(300)
                ->get()->getResultArray(),
            'nombre'
        );

        $info     = (new \App\Services\EnlacesInfoService())->guardadas([$url])[$url] ?? [];
        $original = trim(implode("\n", array_filter([$info['autor'] ?? '', $info['titulo'] ?? '', $info['texto'] ?? ''])));

        $elegibles = $cats ? [] : array_column($this->categorias->orderBy('nombre', 'ASC')->findAll(), 'nombre', 'id');

        $sugerencia = (new \App\Services\ClaudeService())->sugerirEtiquetasEnlace($titulo, $url, $cats, $notas, $existentes, $elegibles, $original);
        if ($sugerencia === null) {
            return $this->response->setStatusCode(502)->setJSON(['error' => 'No se pudieron sugerir etiquetas ahora.']);
        }

        return $this->response->setJSON([
            'etiquetas'  => $sugerencia['etiquetas'],
            'categorias' => array_keys(array_intersect($elegibles, $sugerencia['categorias'])),
        ]);
    }

    /**
     * Guardar cambios mínimos y pasar al siguiente.
     */
    public function revisionGuardar($id)
    {
        $item = $this->enlaces->find($id);
        if (!$item) {
            return redirect()->to(site_url('enlaces/revision'))->with('error', 'Item no encontrado');
        }

        // Datos mínimos: título (requerido en esta revisión), relevancia, visto, fecha, extra
        $data = [
            'titulo'     => trim((string)$this->request->getPost('titulo')),
            'relevancia' => (int)$this->request->getPost('relevancia') ?: 3,
            'visto'      => $this->request->getPost('visto') ? 1 : 0,
            'fecha'      => $this->request->getPost('fecha') ?: $item['fecha'],
            'extra'      => $this->request->getPost('extra') ?: null,
            'titulo_ia'  => 0, // revisado: deja de ser provisional
        ];
        if (!$this->propuestasDisponibles()) unset($data['titulo_ia']);

        if ($data['titulo'] === '') {
            return redirect()->back()->withInput()->with('error', 'El título es obligatorio para cerrar este enlace');
        }

        // Guardar
        if (!$this->enlaces->update($id, $data)) {
            return redirect()->back()->withInput()->with('error', 'No se pudo guardar: ' . json_encode($this->enlaces->errors()));
        }

        // Sincronizar categorías (opcional rápido)
        $this->enlaceCategorias->where('item_id', $id)->delete();
        $categorias = $this->request->getPost('categorias') ?? [];
        foreach ($categorias as $cid) {
            $cid = (int)$cid;
            if ($cid > 0) $this->enlaceCategorias->insert(['item_id' => $id, 'categoria_id' => $cid]);
        }

        // Sincronizar etiquetas por texto coma-separado (rápido)
        // --- SINCRONIZAR ETIQUETAS (por texto coma-separado) ---
        $this->enlaceEtiquetas->where('item_id', $id)->delete();

        $tagsString = trim((string)$this->request->getPost('etiquetas'));
        if ($tagsString !== '') {
            $nombres = array_values(array_unique(array_filter(array_map('trim', explode(',', $tagsString)))));
            foreach ($nombres as $nombre) {
                if ($nombre === '') continue;

                $tid = $this->getOrCreateEtiquetaId($nombre);
                if ($tid > 0) {
                    // evita doble inserción por si el form se reenvía
                    $ya = $this->enlaceEtiquetas
                        ->where(['item_id' => $id, 'etiqueta_id' => $tid])
                        ->first();

                    if (!$ya) {
                        $this->enlaceEtiquetas->insert(['item_id' => $id, 'etiqueta_id' => $tid]);
                    }
                }
            }
        }

        \App\Services\RedEnlacesIA::colocarAlTerminar((int) $id); // ya tiene título: a su grupo de Descubre

        // Ir al siguiente pendiente si lo hay
        $nextId = $this->revisionSiguienteId($id);
        if ($nextId) {
            return redirect()->to(site_url('enlaces/revision/item/' . $nextId))->with('mensaje', 'Guardado');
        }
        return redirect()->to(site_url('enlaces/revision'))->with('mensaje', 'Guardado. No quedan pendientes 🎉');
    }

    /**
     * Borrar y pasar al siguiente.
     */
    public function revisionBorrar($id)
    {
        // Limpia relaciones por si tienes FK suaves
        $this->enlaceCategorias->where('item_id', $id)->delete();
        $this->enlaceEtiquetas->where('item_id', $id)->delete();
        $this->enlaces->delete($id);

        $nextId = $this->revisionSiguienteId($id);
        if ($nextId) {
            return redirect()->to(site_url('enlaces/revision/item/' . $nextId))->with('mensaje', 'Eliminado');
        }
        return redirect()->to(site_url('enlaces/revision'))->with('mensaje', 'Eliminado. No quedan pendientes 🎉');
    }

    /**
     * Saltar y pasar al siguiente (no toca el actual).
     */
    public function revisionSaltar($id)
    {
        $nextId = $this->revisionSiguienteId($id);
        if ($nextId) {
            return redirect()->to(site_url('enlaces/revision/item/' . $nextId));
        }
        return redirect()->to(site_url('enlaces/revision'))->with('msg', 'No quedan pendientes 🎉');
    }

    private function propuestasDisponibles(): bool
    {
        return (new \App\Services\EnlacesPropuestas())->disponible();
    }

    /**
     * «Sin título» = sin título o con el título que puso la IA sin confirmar
     * (titulo_ia = 1). Los archivados no cuentan.
     */
    private function sinConfirmarSql(): string
    {
        return $this->propuestasDisponibles()
            ? '(archivado_at IS NULL AND (titulo IS NULL OR titulo = "" OR titulo_ia = 1))'
            : '(titulo IS NULL OR titulo = "")';
    }

    /**
     * ID del siguiente enlace sin título, posterior al actual.
     */
    private function revisionSiguienteId($currentId)
    {
        $db = \Config\Database::connect();
        $row = $db->table('enlaces_items')
            ->select('id')
            ->where($this->sinConfirmarSql(), null, false)
            ->where('id >', (int)$currentId)
            ->orderBy('id', 'ASC')
            ->get(1)->getRowArray();

        if ($row) return (int)$row['id'];

        // Si no hay posterior, intenta el primero pendiente (cierre de bucle)
        $row = $db->table('enlaces_items')
            ->select('id')
            ->where($this->sinConfirmarSql(), null, false)
            ->orderBy('id', 'ASC')
            ->get(1)->getRowArray();

        return $row ? (int)$row['id'] : null;
    }

    /**
     * Slug consistente (quita acentos y normaliza)
     */
    private function slugify(string $text): string
    {
        $text = trim(mb_strtolower($text, 'UTF-8'));

        // quitar acentos (fallback simple para ES)
        $text = strtr($text, [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
            'ñ' => 'n',
            'Á' => 'a',
            'É' => 'e',
            'Í' => 'i',
            'Ó' => 'o',
            'Ú' => 'u',
            'Ü' => 'u',
            'Ñ' => 'n',
        ]);

        // todo lo no [a-z0-9] -> guión
        $text = preg_replace('/[^a-z0-9]+/i', '-', $text);
        $text = trim($text, '-');

        return $text !== '' ? $text : 'tag';
    }

    /**
     * Devuelve el id de la etiqueta; si no existe la crea.
     * Evita duplicados por slug/nombre y maneja colisión #1062.
     */
    private function getOrCreateEtiquetaId(string $nombre): int
    {
        $nombre = trim($nombre);
        if ($nombre === '') return 0;

        $slug = $this->slugify($nombre);

        // 1) Buscar por slug o por nombre
        $exist = $this->etiquetas
            ->groupStart()
            ->where('slug', $slug)
            ->orWhere('nombre', $nombre)
            ->groupEnd()
            ->first();

        if ($exist) return (int)$exist['id'];

        // 2) Intentar crear
        try {
            $id = $this->etiquetas->insert(['nombre' => $nombre, 'slug' => $slug]);
            return (int)$id;
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            // 1062 duplicate key -> alguien la creó en paralelo o ya existía con otra variante
            if (strpos($e->getMessage(), '1062') !== false) {
                $exist = $this->etiquetas
                    ->groupStart()
                    ->where('slug', $slug)
                    ->orWhere('nombre', $nombre)
                    ->groupEnd()
                    ->first();
                if ($exist) return (int)$exist['id'];
            }
            throw $e; // si es otro error, lo re-lanzamos
        }
    }

    private function esImagenUrl(string $url): bool
    {
        return \App\Services\EnlacesEntrada::esImagenUrl($url);
    }
}
