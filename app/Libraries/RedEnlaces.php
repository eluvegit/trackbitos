<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;

/**
 * Datos de Descubre (`enlaces/descubre`): la red de conocimiento sobre los
 * enlaces guardados. Solo base de datos; la IA está en Services\RedEnlacesIA.
 *
 * Todas las consultas parten de `enlaces_items` sin archivar, así que un enlace
 * borrado o archivado desaparece solo de grupos, informes y búsquedas.
 */
class RedEnlaces
{
    public const MARCAS = ['sirvio' => 'Me sirvió', 'sabido' => 'Ya lo sé', 'no' => 'No me vale'];

    public const PAPELES = [
        'truco'      => ['Para hoy', 'bi-lightning-charge'],
        'base'       => ['Lo básico', 'bi-bricks'],
        'ahorra'     => ['Ahorra tiempo', 'bi-stopwatch'],
        'profundiza' => ['Para meterte a fondo', 'bi-book'],
    ];

    /** Entradas sin escribir nada: qué te apetece, no qué buscas. */
    public const MOMENTOS = [
        'rapido'   => ['Tengo 10 minutos', 'bi-lightning-charge', 'Trucos rápidos, de ver y probar.', ['truco rápido']],
        'aprender' => ['Quiero aprender algo', 'bi-mortarboard', 'Tutoriales y cursos para sentarse un rato.', ['tutorial', 'curso']],
        'ahorrar'  => ['Que me ahorre trabajo', 'bi-stopwatch', 'Herramientas y recursos que ya tienes guardados.', ['herramienta', 'recurso']],
        'inspirar' => ['Necesito ideas', 'bi-lightbulb', 'Inspiración y referencias.', ['inspiración', 'referencia']],
        'sorpresa' => ['Sorpréndeme', 'bi-shuffle', 'De todo un poco, cada uno de un tema distinto.', []],
    ];

    protected BaseConnection $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /** ¿Está la migración pasada y los datos cargados? */
    public function lista(): bool
    {
        return $this->db->tableExists('enlaces_grupos') && $this->db->table('enlaces_grupos')->countAllResults() > 0;
    }

    // ---------------------------------------------------------------- enlaces

    /** ¿Hay tabla de información original (autor, texto, miniatura)? */
    private function conInfo(): bool
    {
        return (new \App\Services\EnlacesInfoService())->disponible();
    }

    private function base()
    {
        $q = $this->db->table('enlaces_items e')
            ->select('e.id, e.titulo, e.url, f.ensena, f.sirve_para, f.conceptos, f.tipo, f.nivel, f.certeza, m.marca')
            ->join('enlaces_fichas f', 'f.item_id = e.id', 'left')
            ->join('enlaces_marcas m', 'm.item_id = e.id', 'left')
            ->where('e.archivado_at', null);
        if ((new \App\Services\EnlacesPropuestas())->disponible()) {
            $q->select('e.titulo_ia'); // título de la IA sin confirmar: se marca con «IA»
        }
        if ($this->conInfo()) {
            $q->select('i.autor AS info_autor, i.titulo AS info_titulo, i.texto AS info_texto, i.imagen AS info_imagen, i.duracion AS info_duracion')
                ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'left', false);
        }

        return $q;
    }

    /** @return array<int, array> enlaces indexados por id, en el orden pedido */
    public function items(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            return [];
        }
        $filas = array_column($this->base()->whereIn('e.id', $ids)->get()->getResultArray(), null, 'id');
        $orden = [];
        foreach ($ids as $id) {
            if (isset($filas[$id])) {
                $orden[$id] = $filas[$id];
            }
        }

        return $orden;
    }

    /** Enlaces al azar de un «momento», cada uno de un tema distinto y sin marcar. */
    public function momento(string $clave, int $n = 6): array
    {
        $tipos = self::MOMENTOS[$clave][3];
        $q = $this->base()->select('g.tema_id, t.nombre AS tema')
            ->join('enlaces_grupo_items gi', 'gi.item_id = e.id')
            ->join('enlaces_grupos g', 'g.id = gi.grupo_id')
            ->join('enlaces_temas t', 't.id = g.tema_id')
            ->where('m.marca', null)
            ->where('f.certeza !=', 'baja');
        if ($tipos) {
            $q->whereIn('f.tipo', $tipos);
        }
        $filas = $q->orderBy('RAND()', '', false)->limit(300)->get()->getResultArray();

        $sal = $temas = [];
        foreach ([true, false] as $estricto) { // primero uno por tema; luego se rellena
            foreach ($filas as $f) {
                if (count($sal) >= $n) {
                    break 2;
                }
                if (isset($sal[$f['id']]) || ($estricto && isset($temas[$f['tema_id']]))) {
                    continue;
                }
                $sal[$f['id']]        = $f;
                $temas[$f['tema_id']] = true;
            }
        }

        return $sal;
    }

    /**
     * Búsqueda sin IA, tolerante: no hace falta acertar con todas las palabras.
     * Puntúa cuántas aparecen en el título, la ficha, los conceptos o el texto original.
     *
     * @return array{grupos: array, enlaces: array}
     */
    public function buscar(string $texto, int $topeGrupos = 6, int $topeEnlaces = 15): array
    {
        $raices = $this->raices($texto);
        if (! $raices) {
            return ['grupos' => [], 'enlaces' => []];
        }
        $info = $this->conInfo();
        // Tabla por tabla: sus cotejamientos pueden no coincidir y juntarlas en un CONCAT falla.
        // Las palabras raras pesan más: en «foto de noche», «noche» dice más que «foto».
        $likes = array_map(fn ($r) => $this->db->escape('%' . $this->db->escapeLikeString($r) . '%'), $raices);
        $cols  = array_map(static fn ($l) => "SUM(e.titulo LIKE $l ESCAPE '!' OR CONCAT_WS(' ', f.conceptos, f.sirve_para, f.ensena) LIKE $l ESCAPE '!'"
            . ($info ? " OR CONCAT_WS(' ', i.autor, i.titulo, i.texto) LIKE $l ESCAPE '!'" : '') . ')', $likes);
        $veces = $this->db->query('SELECT COUNT(*), ' . implode(', ', $cols)
            . ' FROM enlaces_items e LEFT JOIN enlaces_fichas f ON f.item_id = e.id'
            . ($info ? ' LEFT JOIN enlaces_info i ON i.huella = MD5(TRIM(e.url))' : '') . ' WHERE e.archivado_at IS NULL')->getRowArray();
        $veces = array_map('intval', array_values($veces));
        $total = array_shift($veces);

        $puntos = static function (array $pesos) use ($likes, $veces, $total): string {
            $suma = [];
            foreach ($likes as $n => $like) {
                $rareza = number_format(max(0.2, log(max(1, $total) / ($veces[$n] + 1))), 2, '.', '');
                foreach ($pesos as $campo => $peso) {
                    $suma[] = "(CASE WHEN $campo LIKE $like ESCAPE '!' THEN $peso * $rareza ELSE 0 END)";
                }
            }

            return '(' . implode(' + ', $suma) . ') AS puntos';
        };

        $grupos = $this->gruposBase()
            ->select($puntos(['g.nombre' => 3, 'g.para_que' => 2]), false)
            ->having('puntos >', 0)->orderBy('puntos', 'DESC')->limit($topeGrupos)->get()->getResultArray();

        $enlaces = $this->base()
            ->select($puntos(['e.titulo' => 3, 'f.conceptos' => 2, 'f.sirve_para' => 2, 'f.ensena' => 1] + ($info ? ["CONCAT_WS(' ', i.autor, i.titulo, i.texto)" => 1] : [])), false)
            ->having('puntos >', 0)
            ->orderBy('puntos', 'DESC')->orderBy('e.relevancia', 'DESC')->orderBy('e.id', 'DESC')
            ->limit($topeEnlaces * 2)->get()->getResultArray();
        $enlaces = array_filter($enlaces, static fn ($e) => $e['marca'] !== 'no');

        return ['grupos' => $grupos, 'enlaces' => array_slice(array_column($enlaces, null, 'id'), 0, $topeEnlaces, true)];
    }

    /** «estoy pintando muñecos» → ['pinta', 'muñec']: sin relleno ni terminaciones. */
    private function raices(string $texto): array
    {
        $vacias = array_flip(explode(' ', 'estoy esta este esto estos estas para como cómo quiero algo sobre tengo hacer haciendo hago necesito cosas cosa unos unas una uno con que qué los las del por mis más mas muy sin voy aprender saber mejor mejorar usar poder puedo cuando donde tiene hay ver the and ahora empezar'));
        $cortas = ['ia', '3d', 'ai', 'ps'];
        $sal = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($texto), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            $largo = mb_strlen($p);
            if (isset($vacias[$p]) || ($largo < 3 && ! in_array($p, $cortas, true))) {
                continue;
            }
            $raiz = $largo > 6 ? mb_substr($p, 0, max(5, $largo - 3)) : ($largo > 4 ? preg_replace('/s$/u', '', $p) : $p);
            if (! isset($vacias[$raiz])) { // «hacerle» → «hacer»
                $sal[] = $raiz;
            }
        }

        return array_slice(array_values(array_unique($sal)), 0, 8);
    }

    // --------------------------------------------------------- tira del hilo

    /** Dicen qué formato tiene un enlace, no de qué va: no cuentan para relacionar. */
    private const SIN_SENTIDO = 'con para por del los las una unos unas que como sin mas muy sus este esta esto the and for with from desde sobre entre hacer hecho crear usar '
        . 'tutorial truco tecnica recurso herramienta idea lista gratis video reel cuenta canal pagina web sitio enlace instagram youtube tiktok twitter facebook '
        . 'interesante bueno buena mejor mejores util facil rapido rapida distinto varios varias cosa forma manera tipo trabajo referencia ejemplo consejo guia curso detras puesta';

    /**
     * Con qué conecta un enlace, sin IA: compara los conceptos de las fichas (y, con
     * menos peso, el título), contando más las palabras raras. Prefiere enseñar
     * menos a rellenar con parecidos flojos.
     *
     * @return array|null cerca (de lo suyo) y angulo (de otro tema), filas de items() con
     *                    `comparten` y `tema`; grupos; cruce. null si el enlace no está.
     */
    public function hilo(int $id, int $nCerca = 3, int $nAngulo = 2): ?array
    {
        if (! $this->lista() || ! ($item = $this->items([$id])[$id] ?? null)) {
            return null;
        }
        $todos = $this->db->query("SELECT e.id, e.titulo, f.conceptos FROM enlaces_items e
              LEFT JOIN enlaces_fichas f ON f.item_id = e.id LEFT JOIN enlaces_marcas m ON m.item_id = e.id
             WHERE e.archivado_at IS NULL AND (m.marca IS NULL OR m.marca != 'no' OR e.id = ?)", [$id])->getResultArray();
        $huellas = $veces = [];
        foreach ($todos as $f) {
            $huellas[$f['id']] = $h = $this->huella((string) $f['titulo'], (string) $f['conceptos']);
            foreach ($h as $raiz => $_) {
                $veces[$raiz] = ($veces[$raiz] ?? 0) + 1;
            }
        }
        $total = count($huellas);
        $pesos = static function (array $h) use ($veces, $total): array {
            foreach ($h as $raiz => $d) {
                $h[$raiz] = $d[0] * log(($total + 1) / $veces[$raiz]);
            }

            return $h;
        };
        $norma = static fn (array $p): float => sqrt(array_sum(array_map(static fn ($x) => $x * $x, $p))) ?: 1.0;

        $mio  = $pesos($huellas[$id]);
        $nMio = $norma($mio);
        $puntos = $une = [];
        foreach ($huellas as $otro => $h) {
            if ($otro === $id || ! ($comun = array_intersect_key($h, $mio))) {
                continue;
            }
            $p = $pesos($h);
            $s = 0.0;
            $partes = [];
            foreach ($comun as $raiz => $_) {
                $s += $partes[$raiz] = $mio[$raiz] * $p[$raiz];
            }
            $puntos[$otro] = $s / $nMio / $norma($p);
            arsort($partes);
            $une[$otro] = $partes;
        }

        $temas = $grupos = [];
        foreach ($this->db->table('enlaces_grupo_items gi')->select('gi.item_id, gi.grupo_id, g.tema_id, t.nombre')
            ->join('enlaces_grupos g', 'g.id = gi.grupo_id')->join('enlaces_temas t', 't.id = g.tema_id')->get()->getResultArray() as $r) {
            // «Blender: modelado» y «Blender: render» son la misma familia, no otro ángulo.
            $temas[$r['item_id']][trim(explode(':', $r['nombre'])[0])] = $r['nombre'];
            $grupos[$r['item_id']][$r['grupo_id']] = $r['grupo_id'];
        }
        $misTemas  = $temas[$id] ?? [];
        $misGrupos = $grupos[$id] ?? [];
        foreach ($puntos as $otro => $s) { // estar en su mismo grupo ayuda, pero no basta
            $puntos[$otro] = $s + (array_intersect_key($grupos[$otro] ?? [], $misGrupos) ? 0.1 : 0);
        }
        arsort($puntos);

        $cerca = $angulo = $usados = [];
        foreach ($puntos as $otro => $s) {
            if ($s < 0.2 || count($cerca) >= $nCerca) {
                break;
            }
            if (! $misTemas || empty($temas[$otro]) || array_intersect_key($temas[$otro], $misTemas)) {
                $cerca[] = $otro;
            }
        }
        if (! $misTemas) { // sin colocar: su tema es el de lo que más se le parece
            foreach ($cerca as $otro) {
                $misTemas += $temas[$otro] ?? [];
            }
        }
        foreach ($puntos as $otro => $s) {
            if ($s < 0.15 || count($angulo) >= $nAngulo) {
                break;
            }
            $t = $temas[$otro] ?? [];
            // Una sola palabra en común tiene que pesar mucho; y cada ángulo, de un tema distinto.
            if (in_array($otro, $cerca, true) || ! $t || array_intersect_key($t, $misTemas + $usados) || (count($une[$otro]) < 2 && $s < 0.3)) {
                continue;
            }
            $angulo[] = $otro;
            $usados += $t;
        }

        $filas  = $this->items(array_merge($cerca, $angulo));
        $vestir = function (array $ids) use ($filas, $une, $huellas, $temas): array {
            $sal = [];
            foreach ($ids as $i) {
                if (isset($filas[$i])) {
                    $comparten = array_unique(array_map(static fn ($raiz) => $huellas[$i][$raiz][1], array_keys($une[$i])));
                    $sal[$i]   = $filas[$i] + ['comparten' => array_slice(array_values($comparten), 0, 2), 'tema' => array_values($temas[$i] ?? [])[0] ?? ''];
                }
            }

            return $sal;
        };

        $cruce = null;
        foreach ($misGrupos as $g) {
            if ($c = $this->cruces((int) $g, 1)[0] ?? null) {
                $lado = (int) $c['grupo_a'] === (int) $g ? 'b' : 'a';
                preg_match_all('/#(\d{1,6})\b/', (string) $c['idea'], $m);
                $cruce = ['idea' => $c['idea'], 'otro_id' => (int) $c['grupo_' . $lado], 'otro' => $c['nombre_' . $lado], 'items' => $this->items($m[1])];
                break;
            }
        }

        return ['item' => $item, 'cerca' => $vestir($cerca), 'angulo' => $vestir($angulo), 'grupos' => $this->grupos(array_values($misGrupos)), 'cruce' => $cruce];
    }

    /** @return array<string, array{0: float, 1: string}> raíz => [peso, cómo se dice] */
    private function huella(string $titulo, string $conceptos): array
    {
        static $fuera = null;
        $fuera ??= array_flip(explode(' ', self::SIN_SENTIDO));
        $sal = [];
        foreach ([[1.0, explode(',', $conceptos)], [0.5, [preg_replace('~https?://\S+~i', ' ', $titulo) ?? '']]] as $n => [$peso, $frases]) {
            foreach ($frases as $frase) {
                $frase = trim(mb_strtolower($frase));
                $llana = str_replace('inteligencia artificial', 'ia', strtr($frase, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']));
                foreach (preg_split('/[^\p{L}\p{N}]+/u', $llana, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $p) {
                    $uno = mb_strlen($p) > 4 ? preg_replace('/(?<=[^aeiou])es$|s$/', '', $p) : $p;
                    if (isset($fuera[$p]) || isset($fuera[$uno]) || is_numeric($p) || (mb_strlen($p) < 3 && ! in_array($p, ['ia', '3d'], true))) {
                        continue;
                    }
                    $sal['_' . mb_substr($uno, 0, 8)] ??= [$peso, $n === 0 ? $frase : $p];
                }
            }
        }

        return $sal;
    }

    // ---------------------------------------------------------- temas y grupos

    public function temas(): array
    {
        return $this->db->query(
            'SELECT t.*, COUNT(DISTINCT e.id) AS total, COUNT(DISTINCT g.id) AS grupos
               FROM enlaces_temas t
               LEFT JOIN enlaces_grupos g ON g.tema_id = t.id
               LEFT JOIN enlaces_grupo_items gi ON gi.grupo_id = g.id
               LEFT JOIN enlaces_items e ON e.id = gi.item_id AND e.archivado_at IS NULL
              GROUP BY t.id ORDER BY t.orden, t.id'
        )->getResultArray();
    }

    public function tema(int $id): ?array
    {
        return $this->db->table('enlaces_temas')->where('id', $id)->get()->getRowArray();
    }

    private function gruposBase()
    {
        return $this->db->table('enlaces_grupos g')
            ->select('g.*, t.nombre AS tema')
            ->select('(SELECT COUNT(*) FROM enlaces_grupo_items gi JOIN enlaces_items e ON e.id = gi.item_id AND e.archivado_at IS NULL WHERE gi.grupo_id = g.id) AS total', false)
            ->join('enlaces_temas t', 't.id = g.tema_id');
    }

    public function gruposDeTema(int $temaId): array
    {
        return $this->gruposBase()->where('g.tema_id', $temaId)->orderBy('g.orden')->orderBy('g.id')->get()->getResultArray();
    }

    /** @return array<int, array> grupos (todos o los pedidos) indexados por id */
    public function grupos(?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }
        $q = $this->gruposBase();
        if ($ids !== null) {
            $q->whereIn('g.id', array_map('intval', $ids));
        }

        return array_column($q->orderBy('t.orden')->orderBy('g.orden')->orderBy('g.id')->get()->getResultArray(), null, 'id');
    }

    /** Enlaces de un grupo: primero por dónde empezar; los «no me vale», al final. */
    public function itemsDeGrupo(int $grupoId): array
    {
        return array_column($this->base()->select('gi.empieza')
            ->join('enlaces_grupo_items gi', 'gi.item_id = e.id')
            ->where('gi.grupo_id', $grupoId)
            ->orderBy("(m.marca <=> 'no')", '', false)
            ->orderBy('gi.empieza', 'DESC')->orderBy('gi.orden')
            ->get()->getResultArray(), null, 'id');
    }

    /** Grupos que no has abierto nunca, de temas distintos. Cambian cada día (o con $vuelta). */
    public function sabiasQue(int $n = 3, int $vuelta = 0): array
    {
        $filas = $this->gruposBase()
            ->orderBy('(g.abierto_at IS NOT NULL)', '', false)
            ->orderBy("MD5(CONCAT(g.id, '-', CURDATE(), '-', $vuelta))", '', false)
            ->get()->getResultArray();
        $sal = [];
        foreach ($filas as $g) {
            if ((int) $g['total'] > 0 && ! isset($sal[$g['tema_id']])) {
                $g['muestra']        = array_slice($this->itemsDeGrupo((int) $g['id']), 0, 2, true);
                $sal[$g['tema_id']] = $g;
            }
            if (count($sal) >= $n) {
                break;
            }
        }

        return array_values($sal);
    }

    /** Enlaces que no están en ningún grupo (incluye los nuevos, aún sin ficha). */
    public function sueltos(): array
    {
        return array_column($this->base()
            ->where('NOT EXISTS (SELECT 1 FROM enlaces_grupo_items gi WHERE gi.item_id = e.id)', null, false)
            ->orderBy('e.id', 'DESC')->get()->getResultArray(), null, 'id');
    }

    // ------------------------------------------------- colocar enlaces nuevos

    /** Enlaces sin ficha (guardados después de cargar la red), con algo que leer: título o texto original. */
    private function sinFicha()
    {
        $q = $this->db->table('enlaces_items e')
            ->join('enlaces_fichas f', 'f.item_id = e.id', 'left')
            ->where('e.archivado_at', null)
            ->where('f.item_id', null);
        if ($this->conInfo()) {
            $q->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'left', false)
                ->where("(TRIM(COALESCE(e.titulo, '')) != '' OR TRIM(COALESCE(i.texto, i.titulo, '')) != '')", null, false);
        } else {
            $q->where("TRIM(COALESCE(e.titulo, '')) !=", '');
        }

        return $q;
    }

    /**
     * Sin ficha y sin nada que leer (los de Telegram sin título): primero hay que
     * pedir a la web qué son. Los que ya fallaron del todo no cuentan.
     */
    private function sinNadaQueLeer()
    {
        return $this->db->table('enlaces_items e')
            ->join('enlaces_fichas f', 'f.item_id = e.id', 'left')
            ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'left', false)
            ->where('e.archivado_at', null)->where('f.item_id', null)
            ->where("TRIM(COALESCE(e.titulo, '')) =", '')
            ->like('e.url', 'http', 'after')
            ->groupStart()
            ->where('i.huella', null)
            ->orGroupStart()->where('i.estado', 'fallo')->where('i.intentos <', \App\Services\EnlacesInfoService::MAX_INTENTOS)->groupEnd()
            ->groupEnd();
    }

    public function faltanPorLeer(): int
    {
        return $this->lista() && $this->conInfo() ? $this->sinNadaQueLeer()->countAllResults() : 0;
    }

    /** @return list<string> URL por leer: las nunca pedidas primero, alternando servicios */
    public function porLeer(int $tope): array
    {
        return $this->conInfo() ? (new \App\Services\EnlacesInfoService())->turnos(array_column($this->sinNadaQueLeer()->select('e.url')
            ->orderBy('COALESCE(i.intentos, 0)', '', false)->orderBy('e.id', 'DESC')->get()->getResultArray(), 'url'), $tope) : [];
    }

    public function faltanPorColocar(): int
    {
        return $this->lista() ? $this->sinFicha()->countAllResults() : 0;
    }

    /** @return list<int> los más nuevos primero */
    public function porColocar(int $tope = 20): array
    {
        return array_map('intval', array_column($this->sinFicha()->select('e.id')->orderBy('e.id', 'DESC')->limit($tope)->get()->getResultArray(), 'id'));
    }

    /** ¿Le falta la ficha a este enlace? (los que ya la tienen no se vuelven a colocar solos) */
    public function sinColocar(int $id): bool
    {
        return $this->lista() && $this->sinFicha()->where('e.id', $id)->countAllResults() > 0;
    }

    /** Lo que la IA lee de cada enlace: lo que puso la persona + lo que cuenta la propia web. */
    public function paraColocar(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (! $ids) {
            return [];
        }
        $q = $this->db->table('enlaces_items e')->select('e.id, e.titulo, e.url, e.extra')->whereIn('e.id', $ids);
        if ((new \App\Services\EnlacesPropuestas())->disponible()) {
            $q->select('e.titulo_ia');
        }
        if ($this->conInfo()) {
            $q->select('i.titulo AS info_titulo, i.texto AS info_texto, i.autor AS info_autor')
                ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'left', false);
        }
        $filas = array_column($q->get()->getResultArray(), null, 'id');
        foreach (['categorias' => ['enlaces_item_categorias', 'enlaces_categorias', 'categoria_id'], 'etiquetas' => ['enlaces_item_etiquetas', 'enlaces_etiquetas', 'etiqueta_id']] as $campo => [$puente, $tabla, $col]) {
            $rs = $this->db->table("$puente p")->select('p.item_id, t.nombre')->join("$tabla t", "t.id = p.$col")
                ->whereIn('p.item_id', $ids)->get()->getResultArray();
            foreach ($rs as $r) {
                $filas[$r['item_id']][$campo][] = $r['nombre'];
            }
        }

        return $filas;
    }

    /**
     * Guarda la ficha y mete el enlace en sus grupos (al final). Si ya tenía ficha
     * no hace nada: lo que se haya movido a mano no se toca. Con $rehacer cambia
     * la ficha, y los grupos solo si no estaba en ninguno (pudo ponerlo la persona).
     *
     * @param list<int> $grupos
     */
    public function guardarColocacion(int $id, array $ficha, array $grupos, bool $rehacer = false): void
    {
        $this->db->transStart();
        if ($rehacer) {
            $this->db->table('enlaces_fichas')->where('item_id', $id)->delete();
            if ($this->db->table('enlaces_grupo_items')->where('item_id', $id)->countAllResults() > 0) {
                $grupos = [];
            }
        }
        $this->db->table('enlaces_fichas')->ignore(true)->insert([
            'item_id' => $id, 'ensena' => $ficha['ensena'], 'sirve_para' => $ficha['sirve_para'],
            'conceptos' => implode(', ', $ficha['conceptos']), 'tipo' => $ficha['tipo'], 'nivel' => $ficha['nivel'],
            'certeza' => $ficha['certeza'], 'created_at' => date('Y-m-d H:i:s'),
        ]);
        if ($this->db->affectedRows() > 0) {
            foreach ($grupos as $g) {
                $this->db->table('enlaces_grupo_items')->ignore(true)->insert(['grupo_id' => (int) $g, 'item_id' => $id, 'orden' => 999]);
            }
        }
        $this->db->transComplete();
    }

    /** Colocados por la IA después de cargar la red, para echarles un ojo. */
    public function recienColocados(int $dias = 30): array
    {
        $carga = $this->db->table('enlaces_fichas')->selectMin('created_at', 'm')->get()->getRowArray()['m'] ?? null;
        $ids   = array_column($this->db->table('enlaces_fichas')->select('item_id')
            ->where('created_at >', $carga)->where('created_at >=', date('Y-m-d H:i:s', strtotime("-$dias days")))
            ->orderBy('created_at', 'DESC')->limit(60)->get()->getResultArray(), 'item_id');
        $items = $this->items($ids);
        if ($items) {
            $rs = $this->db->table('enlaces_grupo_items gi')->select('gi.item_id, g.id, g.nombre')
                ->join('enlaces_grupos g', 'g.id = gi.grupo_id')->whereIn('gi.item_id', array_keys($items))->get()->getResultArray();
            foreach ($rs as $r) {
                $items[$r['item_id']]['grupos'][(int) $r['id']] = $r['nombre'];
            }
        }

        return $items;
    }

    // ----------------------------------------------------------------- cruces

    public function cruces(?int $grupoId = null, int $tope = 200): array
    {
        $q = $this->db->table('enlaces_cruces c')
            ->select('c.*, a.nombre AS nombre_a, b.nombre AS nombre_b, ta.nombre AS tema_a, tb.nombre AS tema_b')
            ->join('enlaces_grupos a', 'a.id = c.grupo_a')->join('enlaces_grupos b', 'b.id = c.grupo_b')
            ->join('enlaces_temas ta', 'ta.id = a.tema_id')->join('enlaces_temas tb', 'tb.id = b.tema_id')
            ->where('c.estado !=', 'descartado');
        if ($grupoId !== null) {
            $q->groupStart()->where('c.grupo_a', $grupoId)->orWhere('c.grupo_b', $grupoId)->groupEnd();
        }

        return $q->orderBy("(c.estado = 'guardado') DESC", '', false)->orderBy('c.sorpresa', 'DESC')->orderBy('c.id')
            ->limit($tope)->get()->getResultArray();
    }

    /** Un cruce distinto cada día, de los que no has guardado ni descartado. */
    public function cruceDelDia(int $vuelta = 0): ?array
    {
        $c = array_values(array_filter($this->cruces(), static fn ($c) => $c['estado'] === ''));

        return $c ? $c[((int) date('z') * 7 + $vuelta) % count($c)] : null;
    }

    // ---------------------------------------------------------------- frentes

    public function frentes(array $estados, string $orden = 'orden ASC, id ASC'): array
    {
        return array_map([$this, 'abrirFrente'], $this->db->table('enlaces_frentes')
            ->whereIn('estado', $estados)->orderBy($orden)->get()->getResultArray());
    }

    public function frente(int $id): ?array
    {
        $f = $this->db->table('enlaces_frentes')->where('id', $id)->get()->getRowArray();

        return $f ? $this->abrirFrente($f) : null;
    }

    private function abrirFrente(array $f): array
    {
        $f['propuesta'] = json_decode((string) $f['propuesta'], true) ?: null;
        $f['informe']   = json_decode((string) $f['informe'], true) ?: null;

        return $f;
    }

    /** Ids de enlace que nombra un frente: informe, propuesta y «#123» en los textos. */
    public static function idsDeFrente(array $f): array
    {
        $i = $f['informe'] ?? [];
        $p = $f['propuesta'] ?? [];
        preg_match_all('/#(\d{1,6})\b/', (string) json_encode([$i, $p], JSON_UNESCAPED_UNICODE), $m);

        return array_map('intval', array_merge(
            array_column($i['items'] ?? [], 'enlace'),
            array_column($i['sorpresas'] ?? [], 'enlace'),
            $i['cruce']['enlaces'] ?? [],
            $p['enlaces'] ?? [],
            $m[1]
        ));
    }

    // ---------------------------------------------------------------- ajustes

    public function ajuste(string $clave): string
    {
        return (string) ($this->db->table('enlaces_red_ajustes')->where('clave', $clave)->get()->getRowArray()['valor'] ?? '');
    }

    public function fijarAjuste(string $clave, string $valor): void
    {
        $this->db->table('enlaces_red_ajustes')->replace(['clave' => $clave, 'valor' => $valor]);
    }

    // ------------------------------------------------------------ importación

    /**
     * Carga la red inicial. Solo entra con las tablas vacías salvo $forzar, que
     * rehace fichas, temas, grupos, cruces y frentes (las marcas y el perfil se
     * respetan siempre). Se saltan los enlaces que ya no existen o cuyo id
     * apunta a otra URL en esta base de datos.
     */
    public function importar(string $ruta, bool $forzar = false): array
    {
        $d = json_decode((string) @file_get_contents($ruta), true);
        if (! is_array($d) || empty($d['grupos'])) {
            throw new \RuntimeException('No se pudo leer ' . $ruta);
        }
        if ($this->lista() && ! $forzar) {
            throw new \RuntimeException('La red ya está cargada. Con --forzar se rehace y se pierden los cambios hechos a mano en grupos, cruces y frentes.');
        }
        $ahora = date('Y-m-d H:i:s');
        $urls  = array_column($this->db->table('enlaces_items')->select('id, url')->get()->getResultArray(), 'url', 'id');
        $vale  = $fichas = [];
        $saltados = 0;
        foreach ($d['fichas'] as [$id, $huella, $ensena, $sirve, $conceptos, $tipo, $nivel, $certeza]) {
            if (! isset($urls[$id]) || substr(md5($urls[$id]), 0, 8) !== $huella) {
                $saltados++;
                continue;
            }
            $vale[$id] = true;
            $fichas[]  = ['item_id' => $id, 'ensena' => $ensena, 'sirve_para' => $sirve, 'conceptos' => $conceptos, 'tipo' => $tipo, 'nivel' => $nivel, 'certeza' => $certeza, 'created_at' => $ahora];
        }
        if (! $fichas) {
            throw new \RuntimeException('Ningún enlace coincide con los de esta base de datos.');
        }

        $this->db->transException(true)->transStart();
        foreach (['enlaces_fichas', 'enlaces_temas', 'enlaces_grupos', 'enlaces_grupo_items', 'enlaces_cruces', 'enlaces_frentes'] as $t) {
            $this->db->query("DELETE FROM $t");
        }
        $this->db->table('enlaces_fichas')->insertBatch($fichas, null, 200);

        $temaId = $grupoId = $gi = [];
        foreach ($d['temas'] as $i => $t) {
            $this->db->table('enlaces_temas')->insert(['clave' => $t['clave'], 'nombre' => $t['nombre'], 'que_entra' => $t['que_entra'], 'orden' => $i]);
            $temaId[$t['clave']] = $this->db->insertID();
        }
        foreach ($d['grupos'] as $i => $g) {
            $this->db->table('enlaces_grupos')->insert(['tema_id' => $temaId[$g['tema']], 'nombre' => $g['nombre'], 'para_que' => $g['para_que'], 'orden' => $i]);
            $grupoId[$g['k']] = $this->db->insertID();
            foreach (array_values(array_unique($g['enlaces'])) as $o => $item) {
                if (isset($vale[$item])) {
                    $gi[] = ['grupo_id' => $grupoId[$g['k']], 'item_id' => $item, 'empieza' => in_array($item, $g['empieza'], true) ? 1 : 0, 'orden' => $o];
                }
            }
        }
        $this->db->table('enlaces_grupo_items')->insertBatch($gi, null, 200);

        foreach ($d['cruces'] as $c) {
            $this->db->table('enlaces_cruces')->insert(['grupo_a' => $grupoId[$c['a']], 'grupo_b' => $grupoId[$c['b']], 'idea' => $c['idea'], 'sorpresa' => $c['sorpresa']]);
        }

        $util  = array_column($d['util'], null, 'k');
        $json  = static fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE);
        $orden = 0;
        foreach ($d['frentes'] as $f) {
            $u     = $util[$f['k']] ?? null;
            $items = [];
            foreach (array_keys(self::PAPELES) as $papel) {
                if (! empty($u[$papel]['enlace'])) {
                    $items[] = ['papel' => $papel, 'enlace' => $u[$papel]['enlace'], 'texto' => $u[$papel]['texto']];
                }
            }
            $this->db->table('enlaces_frentes')->insert([
                'titulo' => $f['t'], 'descripcion' => $f['d'], 'estado' => 'activo', 'orden' => $orden++,
                'informe' => $u ? $json(['lectura' => '', 'items' => $items, 'sorpresas' => [], 'cruce' => $u['cruce'], 'hueco' => $u['hueco'], 'grupos' => []]) : null,
                'informe_at' => $u ? $ahora : null, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }
        foreach (['guardados' => 'guardado', 'fuera' => 'fuera'] as $lista => $origen) {
            foreach ($d['nuevos'][$lista] as $n) {
                $this->db->table('enlaces_frentes')->insert([
                    'titulo' => $n['nombre'], 'descripcion' => $n['gancho'] ?? $n['sale_de'], 'estado' => 'propuesto', 'orden' => $orden++,
                    'propuesta' => $json(['origen' => $origen, 'experimento' => $n['experimento'], 'enlaces' => $n['enlaces'] ?? [], 'buscar' => $n['buscar'] ?? '']),
                    'created_at' => $ahora, 'updated_at' => $ahora,
                ]);
            }
        }
        if ($this->ajuste('perfil') === '') {
            $this->fijarAjuste('perfil', $d['perfil']);
        }
        $this->db->transComplete();

        return ['fichas' => count($fichas), 'saltados' => $saltados, 'temas' => count($temaId), 'grupos' => count($grupoId), 'cruces' => count($d['cruces'])];
    }
}
