<?php

namespace App\Services;

use App\Libraries\RedEnlaces;

/**
 * Propuestas de la IA para los enlaces sin título (los que llegan de Telegram).
 *
 * Por cada enlace sin título: se lee la web (EnlacesInfoService) y Haiku
 * propone título corto en castellano, 0-2 categorías de las tuyas y etiquetas
 * que reutilicen las que ya usas. Se APLICA en el momento, sin esperar
 * confirmación: título con `titulo_ia = 1` y, si el enlace no tenía,
 * categorías y etiquetas. Así funciona ya en listado, búsqueda, Repaso y
 * Descubre. «Sin título» lo sigue listando hasta que lo aceptes o corrijas.
 *
 * Una tanda (tanda()) = leer unas webs + proponer + colocar en Descubre;
 * la página o `php spark enlaces:preparar` la repiten hasta que no queda nada.
 */
class EnlacesPropuestas
{
    public const TANDA_LEER     = 12;
    public const TANDA_PROPONER = 15;
    public const TANDA_COLOCAR  = 12;

    private $db;
    private EnlacesInfoService $info;
    private static ?bool $hayColumnas = null;

    public function __construct()
    {
        $this->db   = \Config\Database::connect();
        $this->info = new EnlacesInfoService();
    }

    /** ¿Está pasada la migración? Sin ella todo sigue como antes. */
    public function disponible(): bool
    {
        return self::$hayColumnas ??= ($this->db->fieldExists('titulo_ia', 'enlaces_items') && $this->db->tableExists('enlaces_propuestas'));
    }

    public static function hayIA(): bool
    {
        return (bool) env('braintogram.anthropicApiKey');
    }

    // ------------------------------------------------------------ pendientes

    /** Sin título, sin archivar y sin propuesta todavía. */
    private function sinTitulo()
    {
        return $this->db->table('enlaces_items e')
            ->where('e.archivado_at', null)
            ->where("TRIM(COALESCE(e.titulo, '')) =", '')
            ->where('NOT EXISTS (SELECT 1 FROM enlaces_propuestas p WHERE p.item_id = e.id)', null, false);
    }

    /** De esos, los que aún no tienen información de su web (ni la han dado por imposible). */
    private function porLeerQ()
    {
        return $this->sinTitulo()
            ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'left', false)
            ->like('e.url', 'http', 'after')
            ->groupStart()
            ->where('i.huella', null)
            ->orGroupStart()->where('i.estado', 'fallo')->where('i.intentos <', EnlacesInfoService::MAX_INTENTOS)->groupEnd()
            ->groupEnd();
    }

    /** Listos para proponer: ya se intentó leer su web (o no hay nada que leer). */
    private function porProponerQ(bool $sinEsperarWeb = false)
    {
        $q = $this->sinTitulo();
        if (! $sinEsperarWeb && $this->info->disponible()) {
            $q->where("(e.url NOT LIKE 'http%' OR EXISTS (SELECT 1 FROM enlaces_info i WHERE i.huella = MD5(TRIM(e.url))"
                . " AND (i.estado <> 'fallo' OR i.intentos >= " . EnlacesInfoService::MAX_INTENTOS . ')))', null, false);
        }

        return $q;
    }

    /** @return array{leer: int, proponer: int, total: int, colocar: int} */
    public function faltan(): array
    {
        if (! $this->disponible()) {
            return ['leer' => 0, 'proponer' => 0, 'total' => 0, 'colocar' => 0];
        }
        $leer  = $this->info->disponible() ? $this->porLeerQ()->countAllResults() : 0;
        $total = $this->sinTitulo()->countAllResults();
        $red   = new RedEnlaces();

        return ['leer' => $leer, 'proponer' => $total - $leer, 'total' => $total, 'colocar' => self::hayIA() ? $red->faltanPorColocar() : 0];
    }

    /** Lo que se le enseña a la persona como «pendiente de confirmar». */
    public function provisionales(): int
    {
        return $this->disponible()
            ? $this->db->table('enlaces_items')->where('titulo_ia', 1)->where('archivado_at', null)->countAllResults()
            : 0;
    }

    // ----------------------------------------------------------------- tanda

    /**
     * Un paso: lee unas webs, propone unos cuantos y coloca en Descubre lo que
     * ya tiene título. Cabe en una petición web normal (~1 min como mucho).
     *
     * @return array{leidos: int, propuestos: int, colocados: int, quedan: int, error: ?string}
     */
    public function tanda(bool $leer = true, float $segundosLeyendo = 20): array
    {
        $sal = ['leidos' => 0, 'propuestos' => 0, 'colocados' => 0, 'quedan' => 0, 'error' => null];
        if (! $this->disponible()) {
            $sal['error'] = 'Falta pasar la migración (php spark migrate).';
            return $sal;
        }

        // 1. Leer la web de los que no tienen nada (con pausa: Instagram bloquea si vas deprisa)
        if ($leer && $this->info->disponible()) {
            $hasta = microtime(true) + $segundosLeyendo;
            // Primero los nunca pedidos y alternando servicios, para no insistir en los mismos
            $urls  = $this->info->turnos(array_column($this->porLeerQ()->select('e.url')
                ->orderBy('COALESCE(i.intentos, 0)', '', false)->orderBy('e.id', 'DESC')->get()->getResultArray(), 'url'), self::TANDA_LEER);
            foreach ($urls as $url) {
                if (microtime(true) > $hasta) {
                    break;
                }
                $this->db->reconnect();
                $sal['leidos'] += ($this->info->obtener($url)['estado'] ?? '') === 'bloqueo' ? 0 : 1;
                usleep(400_000);
            }
        }

        // 2. Proponer título, categorías y etiquetas
        if (self::hayIA()) {
            $ids = array_map('intval', array_column($this->porProponerQ(! $leer)->select('e.id')->orderBy('e.id', 'DESC')->limit(self::TANDA_PROPONER)->get()->getResultArray(), 'id'));
            if ($ids) {
                try {
                    $sal['propuestos'] = $this->proponer($ids);
                } catch (\RuntimeException $e) {
                    $sal['error'] = $e->getMessage();
                }
            }

            // 3. Ya con título: ficha y grupo de Descubre
            $red = new RedEnlaces();
            if ($sal['error'] === null && $red->lista() && ($ids = $red->porColocar(self::TANDA_COLOCAR))) {
                try {
                    $sal['colocados'] = count((new RedEnlacesIA($red))->colocar($ids));
                } catch (\RuntimeException $e) {
                    $sal['error'] = $e->getMessage();
                }
            }
        } else {
            $sal['error'] = 'Falta la clave de la IA en el .env.';
        }

        $f = $this->faltan();
        $sal['quedan'] = $f['total'] + $f['colocar'];

        return $sal;
    }

    /**
     * La rueda entera para UN enlace recién llegado (bot de Telegram): leer su
     * web, proponer título/categorías/etiquetas y colocarlo en Descubre. Si algo
     * falla no pasa nada: sigue sin título y lo recoge la próxima tanda.
     *
     * @return array{titulo: string, categorias: list<string>, etiquetas: list<string>, error: ?string}
     */
    public function prepararUno(int $id): array
    {
        $sal = ['titulo' => '', 'categorias' => [], 'etiquetas' => [], 'error' => null];
        $url = (string) ($this->db->table('enlaces_items')->select('url')->where('id', $id)->get()->getRow()?->url ?? '');
        if (! $this->disponible() || ! self::hayIA() || $url === '') {
            $sal['error'] = 'sin IA o sin migrar';
            return $sal;
        }
        try {
            $this->info->obtener($url);
            if ($this->sinTitulo()->where('e.id', $id)->countAllResults() > 0) {
                $this->proponer([$id]);
            }
            $red = new RedEnlaces();
            if ($red->sinColocar($id)) {
                (new RedEnlacesIA($red))->colocar([$id]);
            }
        } catch (\Throwable $e) {
            log_message('error', 'EnlacesPropuestas::prepararUno #{id}: {m}', ['id' => $id, 'm' => $e->getMessage()]);
            $sal['error'] = $e->getMessage();
        }

        $sal['titulo']     = (string) ($this->db->table('enlaces_items')->select('titulo')->where('id', $id)->get()->getRow()?->titulo ?? '');
        $sal['categorias'] = array_column($this->db->table('enlaces_item_categorias ic')->select('c.nombre')
            ->join('enlaces_categorias c', 'c.id = ic.categoria_id')->where('ic.item_id', $id)->get()->getResultArray(), 'nombre');
        $sal['etiquetas']  = array_column($this->db->table('enlaces_item_etiquetas ie')->select('t.nombre')
            ->join('enlaces_etiquetas t', 't.id = ie.etiqueta_id')->where('ie.item_id', $id)->get()->getResultArray(), 'nombre');

        return $sal;
    }

    /**
     * Añade una nota de la persona (respuesta en Telegram a un enlace) a sus
     * Notas. Si lo de la IA sigue sin confirmar (titulo_ia = 1), se rehace con
     * esa pista: título, categorías y etiquetas nuevos. Si ya lo confirmó, no
     * se toca nada más que la nota.
     *
     * @return array{titulo: string, categorias: list<string>, etiquetas: list<string>, error: ?string, rehecho: bool}
     */
    public function anadirNota(int $id, string $nota): array
    {
        $item  = $this->db->table('enlaces_items')->where('id', $id)->get()->getRowArray() ?? [];
        $extra = trim((string) ($item['extra'] ?? ''));
        $nota  = trim($nota);
        if ($nota !== '' && ! str_contains($extra, $nota)) {
            $this->db->table('enlaces_items')->where('id', $id)
                ->update(['extra' => $extra === '' ? $nota : $extra . "\n" . $nota, 'updated_at' => date('Y-m-d H:i:s')]);
        }

        $rehacer = $this->disponible() && self::hayIA() && (int) ($item['titulo_ia'] ?? 0) === 1;
        if ($rehacer) {
            $this->db->transStart();
            $this->db->table('enlaces_item_categorias')->where('item_id', $id)->delete();
            $this->db->table('enlaces_item_etiquetas')->where('item_id', $id)->delete();
            $this->db->table('enlaces_propuestas')->where('item_id', $id)->delete();
            $this->db->table('enlaces_items')->where('id', $id)->update(['titulo' => '', 'titulo_ia' => 0]);
            $this->db->transComplete();
        }

        return $this->prepararUno($id) + ['rehecho' => $rehacer];
    }

    // -------------------------------------------------------------- proponer

    /**
     * Pide a Haiku propuesta para estos enlaces y la aplica.
     *
     * @param list<int> $ids como mucho ~20
     * @param bool $rehacer cambiar lo que la IA puso a ciegas (ver rehacerTanda)
     * @return int cuántos han recibido título
     * @throws \RuntimeException si la IA falla
     */
    public function proponer(array $ids, bool $rehacer = false): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return 0;
        }
        $items = array_column($this->db->table('enlaces_items')->select('id, url, extra')->whereIn('id', $ids)->get()->getResultArray(), null, 'id');
        $infos = $this->info->guardadas(array_column($items, 'url'));

        $cats = array_column($this->db->table('enlaces_categorias')->select('id, nombre')->orderBy('nombre')->get()->getResultArray(), 'nombre', 'id');
        $tags = array_column($this->db->table('enlaces_item_etiquetas eie')
            ->select('t.nombre, COUNT(*) AS uso')->join('enlaces_etiquetas t', 't.id = eie.etiqueta_id')
            ->groupBy('t.id, t.nombre')->having('uso >', 1)->orderBy('uso', 'DESC')->limit(300)
            ->get()->getResultArray(), 'nombre');

        $corta   = static fn (?string $s, int $n) => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $s))), 0, $n, '…');
        $enlaces = '';
        foreach ($items as $id => $it) {
            $i = $infos[$it['url']] ?? [];
            $enlaces .= "\n#$id URL: " . $corta($it['url'], 160);
            foreach (['autor' => ['Autor', 120], 'titulo' => ['Título de la web', 300], 'texto' => ['Descripción', 600]] as $k => [$rotulo, $n]) {
                if (trim((string) ($i[$k] ?? '')) !== '') {
                    $enlaces .= "\n$rotulo: " . $corta($i[$k], $n);
                }
            }
            if (trim((string) $it['extra']) !== '') {
                $enlaces .= "\nNotas: " . $corta($it['extra'], 300);
            }
            $enlaces .= "\n";
        }
        $listaCats = EnlacesCategoriasGuia::texto(true, $ids);

        $T = ['type' => 'string'];
        $objeto = static fn (array $p) => ['type' => 'object', 'properties' => $p, 'required' => array_keys($p), 'additionalProperties' => false];
        $r = RedEnlacesIA::llamar(
            RedEnlacesIA::MODELO_MAPA,
            'Una persona guarda enlaces mandándoselos por Telegram, sin título. Para cada enlace propones: '
            . '«titulo»: corto (máx. 80 caracteres), en castellano aunque la web esté en otro idioma, que diga QUÉ hay o qué enseña, en palabras de la persona (p. ej. «Blender: biselar bordes sin romper la malla», «Luz de ventana para retrato con un solo flash»). Nada de «Reel de Instagram» ni «Vídeo interesante»: si solo hay URL y autor, describe lo poco que se sepa. Vacío solo si no hay absolutamente nada. '
            . '«categorias»: 0-' . EnlacesCategoriasGuia::MAX . ' números de la guía de categorías, solo las que encajan claramente. ' . EnlacesCategoriasGuia::INSTRUCCION . ' '
            . '«etiquetas»: 2-5, en minúscula; reutiliza las existentes siempre que sirvan y crea una nueva solo si hace falta de verdad. '
            . '«certeza»: alta si el contenido está claro, media si se intuye, baja si solo hay URL o es vago. Básate solo en los datos: no inventes. Una propuesta por cada enlace.',
            "GUÍA DE CATEGORÍAS\n$listaCats\n\nETIQUETAS QUE YA USA\n" . implode(', ', $tags) . "\n\nENLACES\n$enlaces",
            $objeto(['propuestas' => ['type' => 'array', 'items' => $objeto([
                'id' => ['type' => 'integer'], 'titulo' => $T,
                'categorias' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'etiquetas' => ['type' => 'array', 'items' => $T],
                'certeza' => ['type' => 'string', 'enum' => ['alta', 'media', 'baja']],
            ])]]),
            1500 + 250 * count($items)
        );

        $hechos = 0;
        $vistos = [];
        foreach ($r['propuestas'] as $p) {
            $id = (int) $p['id'];
            if (! isset($items[$id]) || isset($vistos[$id])) {
                continue; // id inventado o repetido
            }
            $vistos[$id] = true;
            $catIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $p['categorias']), static fn ($c) => isset($cats[$c])))), 0, EnlacesCategoriasGuia::MAX);
            $nombres = array_slice(array_values(array_unique(array_filter(array_map(static fn ($t) => mb_substr(mb_strtolower(trim($t)), 0, 60), $p['etiquetas'])))), 0, 5);
            $titulo = mb_substr(trim($p['titulo']), 0, 255);
            if ($rehacer ? $this->reaplicar($id, $titulo, $catIds, $nombres, $p['certeza']) : $this->aplicar($id, $titulo, $catIds, $nombres, $p['certeza'])) {
                $hechos++;
            }
        }
        // Los que la IA se ha saltado: no se reintentan en bucle
        foreach (array_diff(array_keys($items), array_keys($vistos)) as $id) {
            if ($rehacer) {
                $this->db->table('enlaces_propuestas')->where('item_id', $id)->update(['created_at' => date('Y-m-d H:i:s')]);
                continue;
            }
            $this->db->table('enlaces_propuestas')->ignore(true)->insert(['item_id' => $id, 'titulo' => '', 'certeza' => 'baja', 'created_at' => date('Y-m-d H:i:s')]);
        }

        return $hechos;
    }

    // ------------------------------------------------ rehacer categorías

    /** Provisionales (título de la IA sin confirmar) a partir de un id, en orden. */
    public function idsProvisionales(int $desdeId, int $n): array
    {
        return array_map('intval', array_column($this->db->table('enlaces_items')->select('id')
            ->where('titulo_ia', 1)->where('archivado_at', null)->where('id >', $desdeId)
            ->orderBy('id')->limit($n)->get()->getResultArray(), 'id'));
    }

    /**
     * Vuelve a elegir con la guía de categorías actual las categorías de enlaces
     * PROVISIONALES (aún sin confirmar: lo que tienen lo puso la IA). Título y
     * etiquetas no se tocan. Si la IA no da ninguna, se deja como estaba.
     *
     * @param list<int> $ids
     * @return list<array{id: int, titulo: string, antes: list<string>, despues: list<string>}> los que cambian
     * @throws \RuntimeException si la IA falla
     */
    public function recategorizar(array $ids): array
    {
        $items = array_column($this->db->table('enlaces_items')->select('id, titulo, url, extra')
            ->whereIn('id', $ids ?: [0])->where('titulo_ia', 1)->get()->getResultArray(), null, 'id');
        if (! $items) {
            return [];
        }
        $cats  = array_column($this->db->table('enlaces_categorias')->select('id, nombre')->get()->getResultArray(), 'nombre', 'id');
        $infos = $this->info->guardadas(array_column($items, 'url'));
        $tiene = $tags = [];
        foreach ($this->db->table('enlaces_item_categorias')->whereIn('item_id', array_keys($items))->get()->getResultArray() as $c) {
            $tiene[(int) $c['item_id']][] = (int) $c['categoria_id'];
        }
        foreach ($this->db->table('enlaces_item_etiquetas eie')->select('eie.item_id, t.nombre')
            ->join('enlaces_etiquetas t', 't.id = eie.etiqueta_id')->whereIn('eie.item_id', array_keys($items))->get()->getResultArray() as $t) {
            $tags[(int) $t['item_id']][] = $t['nombre'];
        }

        $corta   = static fn (?string $s, int $n) => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $s))), 0, $n, '…');
        $enlaces = '';
        foreach ($items as $id => $it) {
            $i = $infos[$it['url']] ?? [];
            $enlaces .= "\n#$id Título: " . $corta($it['titulo'], 200) . "\nURL: " . $corta($it['url'], 160);
            if (trim((string) ($i['texto'] ?? '')) !== '') {
                $enlaces .= "\nDescripción: " . $corta($i['texto'], 400);
            }
            if (isset($tags[$id])) {
                $enlaces .= "\nEtiquetas: " . implode(', ', $tags[$id]);
            }
            if (trim((string) $it['extra']) !== '') {
                $enlaces .= "\nNotas: " . $corta($it['extra'], 200);
            }
            $enlaces .= "\n";
        }

        $r = RedEnlacesIA::llamar(
            RedEnlacesIA::MODELO_MAPA,
            'Elige las categorías de cada enlace guardado. ' . EnlacesCategoriasGuia::INSTRUCCION
            . ' Para cada enlace da en «categorias» de 0 a ' . EnlacesCategoriasGuia::MAX . ' números de la guía. Básate solo en los datos.',
            "GUÍA DE CATEGORÍAS\n" . EnlacesCategoriasGuia::texto(true) . "\n\nENLACES\n$enlaces",
            ['type' => 'object', 'properties' => ['enlaces' => ['type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false, 'required' => ['id', 'categorias'],
                'properties' => ['id' => ['type' => 'integer'], 'categorias' => ['type' => 'array', 'items' => ['type' => 'integer']]],
            ]]], 'required' => ['enlaces'], 'additionalProperties' => false],
            2000 + 60 * count($items)
        );

        $cambios = [];
        foreach ($r['enlaces'] as $e) {
            $id    = (int) $e['id'];
            $nuevo = array_slice(array_values(array_unique(array_filter(array_map('intval', $e['categorias']), static fn ($c) => isset($cats[$c])))), 0, EnlacesCategoriasGuia::MAX);
            $antes = $tiene[$id] ?? [];
            if (! isset($items[$id]) || ! $nuevo) {
                continue;
            }
            $a = $antes;
            $b = $nuevo;
            sort($a);
            sort($b);
            if ($a === $b) {
                continue;
            }
            $this->db->transStart();
            $this->db->table('enlaces_item_categorias')->where('item_id', $id)->delete();
            foreach ($nuevo as $c) {
                $this->db->table('enlaces_item_categorias')->insert(['item_id' => $id, 'categoria_id' => $c]);
            }
            $this->db->transComplete();
            $cambios[] = [
                'id'      => $id,
                'titulo'  => (string) $items[$id]['titulo'],
                'antes'   => array_map(static fn ($c) => $cats[$c] ?? '?', $antes),
                'despues' => array_map(static fn ($c) => $cats[$c], $nuevo),
            ];
        }

        return $cambios;
    }

    /**
     * Pone la propuesta en el enlace, sin pisar lo que haya puesto la persona:
     * título solo si sigue vacío; categorías y etiquetas solo si no tenía.
     */
    private function aplicar(int $id, string $titulo, array $catIds, array $etiquetas, string $certeza): bool
    {
        $ahora = date('Y-m-d H:i:s');
        $this->db->transStart();
        $this->db->table('enlaces_propuestas')->replace(['item_id' => $id, 'titulo' => $titulo, 'certeza' => $certeza, 'created_at' => $ahora]);

        $puesto = false;
        if (mb_strlen($titulo) >= 2) {
            $this->db->table('enlaces_items')->where('id', $id)->where("TRIM(COALESCE(titulo, '')) =", '')
                ->update(['titulo' => $titulo, 'titulo_ia' => 1, 'updated_at' => $ahora]);
            $puesto = $this->db->affectedRows() > 0;
        }
        if ($catIds && $this->db->table('enlaces_item_categorias')->where('item_id', $id)->countAllResults() === 0) {
            foreach ($catIds as $c) {
                $this->db->table('enlaces_item_categorias')->insert(['item_id' => $id, 'categoria_id' => $c]);
            }
        }
        if ($etiquetas && $this->db->table('enlaces_item_etiquetas')->where('item_id', $id)->countAllResults() === 0) {
            foreach ($etiquetas as $n) {
                if ($tid = $this->etiquetaId($n)) {
                    $this->db->table('enlaces_item_etiquetas')->ignore(true)->insert(['item_id' => $id, 'etiqueta_id' => $tid]);
                }
            }
        }
        $this->db->transComplete();

        return $puesto;
    }

    // ------------------------------------------------- rehacer lo puesto a ciegas

    /** Títulos que pone la IA cuando no tenía nada que leer. */
    private const A_CIEGAS = "sin (descripci|contexto|contenido|texto|informaci|datos|t.tulo)|solo (url|enlace)|no disponible|no identificable|contenido visible";

    /** Cuántos enlaces caben en cada llamada, y lo que cuesta como mucho una llamada típica (en dólares). */
    public const TANDA_REHACER   = 12;
    private const COSTE_LLAMADA = 0.006;

    /** Provisionales cuya web ya se ha podido leer y trae algo de texto. */
    private function recuperados()
    {
        return $this->db->table('enlaces_items e')
            ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'inner', false)
            ->join('enlaces_propuestas p', 'p.item_id = e.id', 'inner')
            ->where('e.archivado_at', null)->where('e.titulo_ia', 1)->where('i.estado', 'ok')
            ->where("CHAR_LENGTH(CONCAT(COALESCE(i.titulo, ''), COALESCE(i.texto, ''))) >= 25", null, false);
    }

    /** Con título a ciegas, propuesto ANTES de poder leer su web: así no se repiten. */
    private function porRetitular()
    {
        return $this->recuperados()->where('p.created_at < i.updated_at', null, false)
            ->where('e.titulo REGEXP ' . $this->db->escape(self::A_CIEGAS), null, false);
    }

    /** Ya retitulados cuya ficha de Descubre aún es la de antes de leer la web. */
    private function porReficha()
    {
        return $this->recuperados()->join('enlaces_fichas f', 'f.item_id = e.id', 'inner')
            ->where('p.created_at >= i.updated_at AND f.created_at < i.updated_at', null, false);
    }

    /** @return array{titulos: int, fichas: int, llamadas: int, coste: float} sin llamar a la IA */
    public function paraRehacer(): array
    {
        $sal = ['titulos' => 0, 'fichas' => 0, 'llamadas' => 0, 'coste' => 0.0];
        if (! $this->disponible() || ! $this->info->disponible() || ! self::hayIA()) {
            return $sal;
        }
        $sal['titulos'] = $this->porRetitular()->countAllResults();
        if ((new RedEnlaces())->lista()) {
            $sal['fichas'] = $this->porReficha()->countAllResults()
                + $this->porRetitular()->join('enlaces_fichas f', 'f.item_id = e.id', 'inner')
                    ->where('f.created_at < i.updated_at', null, false)->countAllResults();
        }
        $sal['llamadas'] = (int) (ceil($sal['titulos'] / self::TANDA_REHACER) + ceil($sal['fichas'] / self::TANDA_REHACER));
        $sal['coste']    = $sal['llamadas'] * self::COSTE_LLAMADA;

        return $sal;
    }

    /**
     * Un paso = UNA llamada a la IA: primero títulos y, cuando no quedan, fichas
     * de Descubre. Se repite hasta que `hechos` sea 0.
     *
     * @return array{paso: string, hechos: int}
     * @throws \RuntimeException si la IA falla (no se pierde nada: sigue pendiente)
     */
    public function rehacerTanda(): array
    {
        $ids = static fn ($q): array => array_map('intval', array_column($q->select('e.id')->orderBy('e.id', 'DESC')
            ->limit(self::TANDA_REHACER)->get()->getResultArray(), 'id'));
        if (! $this->disponible() || ! $this->info->disponible()) {
            return ['paso' => 'fin', 'hechos' => 0];
        }
        if ($t = $ids($this->porRetitular())) {
            $this->proponer($t, true);

            return ['paso' => 'titulos', 'hechos' => count($t)];
        }
        $red = new RedEnlaces();
        if ($red->lista() && ($t = $ids($this->porReficha()))) {
            (new RedEnlacesIA($red))->colocar($t, true);
            // Las que la IA se haya saltado se dan por vistas, para no insistir
            $this->db->query('UPDATE enlaces_fichas f JOIN enlaces_items e ON e.id = f.item_id JOIN enlaces_info i ON i.huella = MD5(TRIM(e.url))'
                . ' SET f.created_at = ? WHERE f.created_at < i.updated_at AND f.item_id IN (' . implode(',', $t) . ')', [date('Y-m-d H:i:s')]);

            return ['paso' => 'fichas', 'hechos' => count($t)];
        }

        return ['paso' => 'fin', 'hechos' => 0];
    }

    /** Como aplicar(), pero cambiando lo que puso la IA. Si la persona lo ha confirmado entretanto, no se toca. */
    private function reaplicar(int $id, string $titulo, array $catIds, array $etiquetas, string $certeza): bool
    {
        $ahora = date('Y-m-d H:i:s');
        $vale  = mb_strlen($titulo) >= 2 && ! preg_match('/' . self::A_CIEGAS . '/iu', $titulo);
        $this->db->transStart();
        $sigue = $this->db->table('enlaces_items')->where('id', $id)->where('titulo_ia', 1)->countAllResults() > 0;
        if (! $sigue || ! $vale) {
            $this->db->table('enlaces_propuestas')->where('item_id', $id)->update(['created_at' => $ahora]);
            $this->db->transComplete();

            return false;
        }
        if ($catIds) {
            $this->db->table('enlaces_item_categorias')->where('item_id', $id)->delete();
        }
        if ($etiquetas) {
            $this->db->table('enlaces_item_etiquetas')->where('item_id', $id)->delete();
        }
        $this->db->table('enlaces_items')->where('id', $id)->update(['titulo' => '']);
        $puesto = $this->aplicar($id, $titulo, $catIds, $etiquetas, $certeza);
        $this->db->transComplete();

        return $puesto;
    }

    // --------------------------------------------------------------- aceptar

    /**
     * Confirma un enlace: deja de ser provisional. Si llegan título, categorías
     * o etiquetas, los guarda (null = no tocar ese campo).
     *
     * @param list<int>|null    $catIds
     * @param list<string>|null $etiquetas
     */
    public function aceptar(int $id, ?string $titulo = null, ?array $catIds = null, ?array $etiquetas = null): bool
    {
        $item = $this->db->table('enlaces_items')->where('id', $id)->get()->getRowArray();
        if (! $item) {
            return false;
        }
        $datos = ['titulo_ia' => 0, 'updated_at' => date('Y-m-d H:i:s')];
        if ($titulo !== null) {
            $titulo = mb_substr(trim($titulo), 0, 255);
            if (mb_strlen($titulo) < 2) {
                return false;
            }
            $datos['titulo'] = $titulo;
        } elseif (mb_strlen(trim((string) $item['titulo'])) < 2) {
            return false; // sin título no hay nada que aceptar
        }

        $this->db->transStart();
        $this->db->table('enlaces_items')->where('id', $id)->update($datos);
        if ($catIds !== null) {
            $validas = $catIds ? array_map('intval', array_column($this->db->table('enlaces_categorias')->select('id')->whereIn('id', $catIds)->get()->getResultArray(), 'id')) : [];
            $this->db->table('enlaces_item_categorias')->where('item_id', $id)->delete();
            foreach ($validas as $c) {
                $this->db->table('enlaces_item_categorias')->insert(['item_id' => $id, 'categoria_id' => $c]);
            }
        }
        if ($etiquetas !== null) {
            $this->db->table('enlaces_item_etiquetas')->where('item_id', $id)->delete();
            foreach (array_unique(array_filter(array_map('trim', $etiquetas))) as $n) {
                if ($tid = $this->etiquetaId($n)) {
                    $this->db->table('enlaces_item_etiquetas')->ignore(true)->insert(['item_id' => $id, 'etiqueta_id' => $tid]);
                }
            }
        }
        $this->db->transComplete();

        return $this->db->transStatus();
    }

    // ---------------------------------------------------------------- comunes

    /** Id de la etiqueta por nombre o slug; la crea si no existe (como Enlaces::getOrCreateEtiquetaId). */
    private function etiquetaId(string $nombre): int
    {
        $nombre = trim($nombre);
        if ($nombre === '') {
            return 0;
        }
        $slug = self::slug($nombre);
        $t    = $this->db->table('enlaces_etiquetas');
        $hay  = $t->select('id')->groupStart()->where('slug', $slug)->orWhere('nombre', $nombre)->groupEnd()->get()->getRowArray();
        if ($hay) {
            return (int) $hay['id'];
        }
        try {
            $this->db->table('enlaces_etiquetas')->insert(['nombre' => $nombre, 'slug' => $slug]);
            return (int) $this->db->insertID();
        } catch (\Throwable $e) {
            $hay = $this->db->table('enlaces_etiquetas')->select('id')->where('slug', $slug)->get()->getRowArray();
            return (int) ($hay['id'] ?? 0);
        }
    }

    private static function slug(string $texto): string
    {
        $texto = strtr(trim(mb_strtolower($texto, 'UTF-8')), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $texto = trim((string) preg_replace('/[^a-z0-9]+/i', '-', $texto), '-');

        return $texto !== '' ? $texto : 'tag';
    }
}
