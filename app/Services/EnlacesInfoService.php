<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Información pública de un enlace: autor, título y texto originales, fecha,
 * duración y una copia pequeña de la miniatura (las de Instagram caducan).
 * Sin claves de API: sale de las etiquetas que cada web publica para las
 * vistas previas. Se guarda en `enlaces_info` por MD5(url).
 *
 * Estados: ok · nada (la página no cuenta nada, no se reintenta) · fallo (no
 * respondió; se reintenta hasta MAX_INTENTOS).
 *
 * Bloqueos: cuando una red social no enseña un enlace se prueba con otro que
 * antes sí se leía. Si ese se lee, es cosa del enlace (borrado, privado o
 * solo con sesión); si tampoco, es que nos bloquean: el servicio descansa DESCANSO segundos, al
 * enlace no se le cuenta el intento (estado «bloqueo», que no se guarda) y
 * mientras tanto se sigue con los demás servicios.
 */
class EnlacesInfoService
{
    public const CARPETA      = 'enlaces-img';
    public const MAX_INTENTOS = 3;

    /** Segundos que se deja en paz a un servicio que nos bloquea. */
    private const DESCANSO = 1800;

    /** Si otro enlace del servicio se leyó hace menos de esto, no hay bloqueo. */
    private const CONFIANZA = 180;

    /** Así empiezan los motivos que sí significan que el enlace está roto (van primero en «Quizá rotos»). */
    public const MOTIVOS_ROTO = ['Ya no existe'];

    private const CAMPOS     = ['huella', 'servicio', 'estado', 'intentos', 'autor', 'titulo', 'texto', 'publicado', 'duracion', 'imagen', 'updated_at'];
    private const AGENTE     = 'Mozilla/5.0 (compatible; LinkPreview/1.0)';
    private const MAX_PAGINA = 5_000_000;
    private const MAX_IMAGEN = 8_000_000;

    private const SERVICIOS = [
        'instagram' => ['instagram.com'],
        'youtube'   => ['youtube.com', 'youtu.be'],
        'tiktok'    => ['tiktok.com'],
        'x'         => ['x.com', 'twitter.com'],
        'facebook'  => ['facebook.com', 'fb.watch'],
        'pinterest' => ['pinterest.com', 'pinterest.es', 'pin.it'],
    ];

    /** Títulos que pone la web cuando en realidad no enseña el contenido. */
    private const TITULOS_VACIOS = '/^(instagram|facebook|x|twitter|tiktok( - make your day)?|(- )?youtube|pinterest|log ?in.*|iniciar sesi[oó]n.*|just a moment.*|un momento.*|access denied|attention required.*|google drive: sign-in|page not found|404.*|error)$/iu';

    private static ?bool $hayTabla = null;
    private static ?bool $hayMotivo = null;
    private ?string $motivo = null;
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /** ¿Está la migración pasada? Si no, todo sigue funcionando sin información. */
    public function disponible(): bool
    {
        return self::$hayTabla ??= $this->db->tableExists('enlaces_info');
    }

    /** ¿Está la columna `motivo`? Sin ella todo funciona, solo que sin explicar el fallo. */
    public function conMotivo(): bool
    {
        return self::$hayMotivo ??= $this->disponible() && $this->db->fieldExists('motivo', 'enlaces_info');
    }

    public static function huella(string $url): string
    {
        return md5(trim($url));
    }

    /** URL pública de la miniatura, o ''. */
    public static function imagenUrl(?string $imagen): string
    {
        return $imagen ? base_url(self::CARPETA . '/' . $imagen) : '';
    }

    public static function servicio(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (self::SERVICIOS as $nombre => $dominios) {
            foreach ($dominios as $d) {
                if ($host === $d || str_ends_with($host, '.' . $d)) {
                    return $nombre;
                }
            }
        }

        return 'web';
    }

    /**
     * Lo ya guardado de varias URL, sin salir a internet.
     *
     * @param list<string> $urls
     * @return array<string, array> indexado por la URL tal cual se pasó
     */
    public function guardadas(array $urls): array
    {
        $urls = array_filter($urls);
        if (! $urls || ! $this->disponible()) {
            return [];
        }
        $filas = array_column($this->db->table('enlaces_info')->where('estado', 'ok')
            ->whereIn('huella', array_values(array_unique(array_map([self::class, 'huella'], $urls))))
            ->get()->getResultArray(), null, 'huella');
        $sal = [];
        foreach ($urls as $u) {
            if (isset($filas[self::huella($u)])) {
                $sal[$u] = $filas[self::huella($u)];
            }
        }

        return $sal;
    }

    /**
     * Información de una URL: la guardada o, si falta, la pide y la guarda.
     * Con $forzar se vuelve a pedir aunque se diera por imposible.
     */
    public function obtener(string $url, bool $forzar = false): ?array
    {
        $url = trim($url);
        if (! $this->disponible() || ! preg_match('~^https?://~i', $url)) {
            return null;
        }
        $huella = self::huella($url);
        $hay    = $this->db->table('enlaces_info')->where('huella', $huella)->get()->getRowArray();
        if ($hay && ! $forzar && ($hay['estado'] !== 'fallo' || $hay['intentos'] >= self::MAX_INTENTOS)) {
            return $hay;
        }

        $fila = array_fill_keys(self::CAMPOS, null);
        $fila['servicio'] = self::servicio($url);
        $this->motivo     = null;
        cache()->save('enl_ultimo', $fila['servicio'], 3600);
        try {
            $d = $this->pedir($url, $fila['servicio']);
            $fila['estado'] = $d === null ? 'nada' : 'ok';
            if ($d !== null) {
                $fila['autor']     = $this->recortar($d['autor'] ?? '', 190);
                $fila['titulo']    = $this->recortar($d['titulo'] ?? '', 300);
                $fila['texto']     = $this->recortar($d['texto'] ?? '', 4000, true);
                $t = ! empty($d['publicado']) ? strtotime($d['publicado']) : false;
                $fila['publicado'] = $t ? date('Y-m-d', $t) : null;
                $fila['duracion']  = ! empty($d['duracion']) ? (int) $d['duracion'] : null;
                $fila['imagen']    = ! empty($d['imagen']) ? $this->copiarImagen($d['imagen'], $huella) : null;
            }
        } catch (\RuntimeException $e) {
            log_message('info', 'EnlacesInfo: {u} {m}', ['u' => $url, 'm' => $e->getMessage()]);
            $fila['estado'] = 'fallo';
            $claro          = $this->motivo !== null; // la propia web ha dicho qué pasa
            $this->motivo ??= self::explicar($e->getMessage());
            if (! $claro && $fila['servicio'] !== 'web') {
                $bloqueo = $this->nosBloquea($fila['servicio'], $url);
                if ($bloqueo === true) {
                    return ['estado' => 'bloqueo', 'huella' => $huella] + $fila;
                }
                if ($bloqueo === false) {
                    $this->motivo = 'No se deja ver sin sesión, o está borrado: ábrelo';
                }
            }
        }
        if ($fila['estado'] === 'ok' && $fila['servicio'] !== 'web') {
            cache()->save('enl_lee_' . $fila['servicio'], 1, self::CONFIANZA);
            cache()->delete('enl_descansa_' . $fila['servicio']);
        }
        $fila['huella']     = $huella;
        $fila['intentos']   = min(200, (int) ($hay['intentos'] ?? 0) + 1);
        $fila['updated_at'] = date('Y-m-d H:i:s');
        if ($this->conMotivo()) {
            $fila['motivo'] = $fila['estado'] === 'ok' ? null : $this->motivo;
        }
        $this->db->table('enlaces_info')->replace($fila);

        return $fila;
    }

    // ------------------------------------------------- bloqueos y turnos

    /** El mensaje técnico, en palabras para el listado. */
    private static function explicar(string $m): string
    {
        return match (true) {
            (bool) preg_match('/HTTP (401|402|403|429|451|503)$/', $m, $x) => "La web nos bloquea ({$x[1]}): seguramente funciona",
            (bool) preg_match('/HTTP (\d+)$/', $m, $x)                     => "Da error {$x[1]}",
            str_starts_with($m, 'el dominio no existe')                    => 'Ya no existe: no se encuentra la web',
            str_starts_with($m, 'sin datos')                               => 'Bloqueado o borrado: no se sabe',
            default                                                        => 'No responde',
        };
    }

    /**
     * Tras un fallo: ¿es cosa del servicio o del enlace? Se prueba con otros
     * dos que antes se leían. null = no hay con qué comparar.
     */
    private function nosBloquea(string $servicio, string $url): ?bool
    {
        if (cache('enl_lee_' . $servicio)) {
            return false;
        }
        if (cache('enl_descansa_' . $servicio)) {
            return true;
        }
        $testigos = array_column($this->db->table('enlaces_items e')->select('e.url')
            ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'inner', false)
            ->where('i.estado', 'ok')->where('i.servicio', $servicio)->where('e.url !=', $url)
            ->orderBy('i.updated_at', 'DESC')->limit(30)->get()->getResultArray(), 'url');
        if (! $testigos) {
            return null;
        }
        shuffle($testigos);
        foreach (array_slice($testigos, 0, 2) as $t) {
            try {
                if ($this->pedir(trim($t), $servicio) !== null) {
                    cache()->save('enl_lee_' . $servicio, 1, self::CONFIANZA);

                    return false;
                }
            } catch (\RuntimeException $e) {
                // se prueba con el siguiente
            }
        }
        cache()->save('enl_descansa_' . $servicio, 1, self::DESCANSO);
        log_message('info', 'EnlacesInfo: {s} nos bloquea, descansa', ['s' => $servicio]);

        return true;
    }

    /** @return list<string> servicios que ahora mismo nos bloquean */
    public function descansan(): array
    {
        return array_values(array_filter(array_keys(self::SERVICIOS), static fn (string $s): bool => (bool) cache('enl_descansa_' . $s)));
    }

    /**
     * Reparte los turnos: quita los servicios que descansan y alterna el resto
     * (un Instagram, un YouTube, una web…), empezando por uno distinto del último.
     *
     * @param list<string> $urls ya ordenadas por preferencia
     * @return list<string>
     */
    public function turnos(array $urls, int $tope): array
    {
        $fuera  = array_flip($this->descansan());
        $montones = [];
        foreach ($urls as $u) {
            $s = self::servicio($u);
            if (! isset($fuera[$s])) {
                $montones[$s][] = $u;
            }
        }
        $ultimo = (string) cache('enl_ultimo');
        if (isset($montones[$ultimo])) {
            $m = $montones[$ultimo];
            unset($montones[$ultimo]);
            $montones[$ultimo] = $m;
        }
        $sal = [];
        for ($k = 0; $montones && count($sal) < $tope; $k++) {
            foreach ($montones as $s => $m) {
                if (! isset($m[$k])) {
                    unset($montones[$s]);
                } elseif (count($sal) < $tope) {
                    $sal[] = $m[$k];
                }
            }
        }

        return $sal;
    }

    /** Sospechosos (sin archivar) que no se han vuelto a mirar desde $desde. */
    private function sospechosos(string $desde)
    {
        return $this->db->table('enlaces_items e')
            ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'inner', false)
            ->whereIn('i.estado', ['fallo', 'nada'])->where('e.archivado_at', null)
            ->where('i.updated_at <', $desde);
    }

    /**
     * Vuelve a mirar el siguiente sospechoso.
     *
     * @return array{estado: string, url: string, faltan: int} estado «fin» = no queda ninguno que se pueda mirar ahora
     */
    public function comprobarSiguiente(string $desde): array
    {
        $urls = array_values(array_unique(array_column($this->sospechosos($desde)->select('e.url')
            ->orderBy('e.id', 'DESC')->get()->getResultArray(), 'url')));
        $url  = $this->turnos($urls, 1)[0] ?? null;
        $i    = $url !== null ? $this->obtener($url, true) : null;
        $hecho = $i && $i['estado'] !== 'bloqueo';

        return ['estado' => $i['estado'] ?? 'fin', 'url' => (string) $url, 'faltan' => count($urls) - ($hecho ? 1 : 0)];
    }

    /** Enlaces a los que les falta información. */
    private function sinInfo()
    {
        return $this->db->table('enlaces_items e')
            ->join('enlaces_info i', 'i.huella = MD5(TRIM(e.url))', 'left', false)
            ->like('e.url', 'http', 'after')
            ->groupStart()
            ->where('i.huella', null)
            ->orGroupStart()->where('i.estado', 'fallo')->where('i.intentos <', self::MAX_INTENTOS)->groupEnd()
            ->groupEnd();
    }

    public function faltan(): int
    {
        return $this->disponible() ? $this->sinInfo()->countAllResults() : 0;
    }

    /** @return list<string> URL por completar: primero las nunca pedidas, alternando servicios */
    public function pendientes(int $tope): array
    {
        return $this->turnos(array_column($this->sinInfo()->select('e.url')
            ->orderBy('COALESCE(i.intentos, 0)', '', false)->orderBy('e.id', 'DESC')
            ->get()->getResultArray(), 'url'), $tope);
    }

    /** Deja que se vuelvan a intentar los que se dieron por imposibles. */
    public function reintentar(): void
    {
        $this->db->table('enlaces_info')->where('estado', 'fallo')->update(['intentos' => 0]);
    }

    // ------------------------------------------------- llevar de una copia a otra

    public function exportar(string $ruta): int
    {
        $filas = $this->db->table('enlaces_info')->where('estado !=', 'fallo')->get()->getResultArray();
        if (file_put_contents($ruta, json_encode($filas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
            throw new \RuntimeException('No se pudo escribir ' . $ruta);
        }

        return count($filas);
    }

    /** @return array{nuevas: int, sinImagen: int} */
    public function importar(string $ruta): array
    {
        $filas = json_decode((string) @file_get_contents($ruta), true);
        if (! is_array($filas)) {
            throw new \RuntimeException('No se pudo leer ' . $ruta);
        }
        $hay = array_flip(array_column($this->db->table('enlaces_info')->select('huella')->where('estado', 'ok')->get()->getResultArray(), 'huella'));
        $nuevas = $sinImagen = 0;
        foreach ($filas as $f) {
            if (! preg_match('/^[0-9a-f]{32}$/', (string) ($f['huella'] ?? '')) || isset($hay[$f['huella']])) {
                continue;
            }
            $f = array_intersect_key($f, array_flip(self::CAMPOS));
            if (! empty($f['imagen']) && ! is_file(FCPATH . self::CARPETA . '/' . basename($f['imagen']))) {
                $f['imagen'] = null;
                $sinImagen++;
            }
            $this->db->table('enlaces_info')->replace($f);
            $nuevas++;
        }

        return ['nuevas' => $nuevas, 'sinImagen' => $sinImagen];
    }

    // ------------------------------------------------------------ cada servicio

    /**
     * @return array{autor?: string, titulo?: string, texto?: string, publicado?: string, duracion?: int, imagen?: string}|null null = no cuenta nada
     * @throws \RuntimeException si no responde o nos bloquea
     */
    private function pedir(string $url, string $servicio): ?array
    {
        if ($servicio === 'youtube' && preg_match('~(?:youtu\.be/|/shorts/|/live/|/embed/|[?&]v=)([\w-]{11})(?![\w-])~', $url, $m)) {
            return $this->youtube($m[1]);
        }

        if ($servicio === 'x') { // con «/video/1» detrás, X no enseña nada aunque exista
            $url = preg_replace('~(/status/\d+)/(?:video|photo)/\d+~', '$1', $url);
        }

        // Instagram, en inglés: así la fecha y las comillas llegan siempre con el mismo formato.
        $r = $this->bajar($url, self::MAX_PAGINA, [], $servicio === 'instagram' ? 'en' : 'es-ES,es;q=0.9,en;q=0.7');
        if (in_array($r['codigo'], [404, 410], true)) {
            $this->motivo = 'Ya no existe: error ' . $r['codigo'];

            return null;
        }
        if ($r['codigo'] >= 400) {
            throw new \RuntimeException('HTTP ' . $r['codigo']);
        }
        if ($r['tipo'] !== '' && ! str_contains($r['tipo'], 'html')) {
            $this->motivo = 'Es un archivo, no una página: funciona';

            return str_starts_with($r['tipo'], 'image/') ? ['imagen' => $r['url']] : null;
        }
        $m = $this->metas($r['cuerpo']);

        switch ($servicio) {
            case 'instagram':
                $d = $this->instagram($m);
                break;
            case 'tiktok':
                $d = $this->tiktok($r['cuerpo']);
                break;
            case 'x':
                $d = $this->x($m) ?? $this->xEmbed($url);
                break;
            case 'facebook':
                $partes = array_map('trim', explode(' | ', $m['og:title'] ?? ''));
                $d = isset($m['og:title']) ? [
                    'autor'  => count($partes) > 2 ? end($partes) : '',
                    'texto'  => $m['og:description'] ?? '',
                    'imagen' => $m['og:image'] ?? '',
                ] : null;
                break;
            default:
                return $this->generico($m, $r['url']);
        }
        if ($d === null) {
            // Una red social sin datos es un muro de acceso o una publicación
            // borrada, y no se distinguen: cuenta como fallo y se reintenta.
            throw new \RuntimeException('sin datos (¿bloqueado o borrado?)');
        }

        return $d + ['titulo' => $this->primeraLinea($d['texto'] ?? '')];
    }

    private function generico(array $m, string $base): ?array
    {
        $titulo = $m['og:title'] ?? $m['twitter:title'] ?? $m['title'] ?? '';
        if (preg_match(self::TITULOS_VACIOS, trim($titulo))) {
            $titulo = '';
        }
        $titulo = preg_replace('/ - Google Drive$/', '', $titulo);
        $texto  = $m['og:description'] ?? $m['description'] ?? '';
        $imagen = $m['og:image'] ?? $m['twitter:image'] ?? $m['twitter:image:src'] ?? '';
        if ($titulo === '' && ($texto === '' || $imagen === '')) {
            $this->motivo = 'Responde, pero sin título';

            return null;
        }

        return [
            'titulo'    => $titulo,
            'autor'     => preg_match('~^https?://~', $m['author'] ?? '') ? '' : ($m['author'] ?? ''),
            'texto'     => $texto,
            'publicado' => $m['article:published_time'] ?? '',
            'imagen'    => $imagen !== '' ? $this->absoluta($imagen, $base) : '',
        ];
    }

    private function youtube(string $id): ?array
    {
        $d = [];
        // oEmbed: poco pero fiable. Dice también si el vídeo ya no existe.
        $o = $this->bajar('https://www.youtube.com/oembed?format=json&url=' . urlencode('https://www.youtube.com/watch?v=' . $id), 100_000);
        $j = json_decode($o['cuerpo'], true);
        if ($o['codigo'] === 200 && is_array($j)) {
            $d = ['titulo' => $j['title'] ?? '', 'autor' => $j['author_name'] ?? '', 'imagen' => "https://i.ytimg.com/vi/$id/hqdefault.jpg"];
        } elseif (in_array($o['codigo'], [400, 404], true)) {
            $this->motivo = 'Ya no existe: vídeo borrado';

            return null;
        }

        // La página añade descripción, duración y fecha.
        try {
            $html = $this->bajar('https://www.youtube.com/watch?v=' . $id, self::MAX_PAGINA, ['Cookie: SOCS=CAI'])['cuerpo'];
            $dato = static fn (string $k): string => preg_match('/"' . $k . '":"((?:[^"\\\\]|\\\\.)*+)"/', $html, $m) ? (string) json_decode('"' . $m[1] . '"') : '';
            $d['texto']     = $dato('shortDescription');
            $d['duracion']  = (int) $dato('lengthSeconds');
            $d['publicado'] = $dato('publishDate');
            if (empty($d['titulo']) && ($autor = $dato('ownerChannelName')) !== '') { // no deja insertar: oEmbed no contesta
                $d['titulo'] = $this->metas($html)['og:title'] ?? '';
                $d['autor']  = $autor;
                $d['imagen'] = "https://i.ytimg.com/vi/$id/hqdefault.jpg";
            }
        } catch (\RuntimeException $e) {
            // con lo de oEmbed basta
        }
        if (empty($d['titulo'])) {
            throw new \RuntimeException('YouTube HTTP ' . $o['codigo']);
        }

        return $d;
    }

    private function instagram(array $m): ?array
    {
        $titulo = $m['og:title'] ?? '';
        $desc   = $m['og:description'] ?? $m['description'] ?? '';
        if ($titulo === '' || preg_match(self::TITULOS_VACIOS, $titulo)) {
            return null;
        }
        $d = ['imagen' => $m['og:image'] ?? '', 'texto' => ''];
        if (preg_match('/^(.*?) ?\((@[\w.]+)\)/su', $m['twitter:title'] ?? '', $x)) {
            $d['autor'] = trim($x[1] . ' (' . $x[2] . ')');
        } elseif (preg_match('/^(.*?) on Instagram/su', $titulo, $x)) {
            $d['autor'] = $x[1];
        }
        if (preg_match('/ on Instagram: ["“](.*)["”]\s*$/su', $titulo, $x) || preg_match('/: ["“](.*)["”]\.?\s*$/su', $desc, $x)) {
            $d['texto'] = $x[1];
        }
        if ($d['texto'] === '' && ! str_contains($titulo, ' on Instagram') && preg_match('/^(.*?) ?\((@[\w.]+)\)/su', $titulo, $x)) { // un perfil
            $d['autor'] = trim($x[1] . ' (' . $x[2] . ')');
            $d['titulo'] = 'Perfil de ' . $x[1];
        }
        if (preg_match('/ on ([A-Z][a-z]+ \d{1,2}, \d{4})/', $desc, $x)) {
            $d['publicado'] = $x[1];
        }

        return $d;
    }

    private function tiktok(string $html): ?array
    {
        if (! preg_match('~id="__UNIVERSAL_DATA_FOR_REHYDRATION__"[^>]*>(.*?)</script>~s', $html, $x)) {
            return null;
        }
        $j = json_decode($x[1], true)['__DEFAULT_SCOPE__'] ?? [];
        $v = $j['webapp.video-detail'] ?? $j['webapp.reflow.video.detail'] ?? [];
        $i = $v['itemInfo']['itemStruct'] ?? null;
        if (! $i) {
            if (! empty($v['statusCode'])) {
                $this->motivo = str_contains((string) ($v['statusMsg'] ?? ''), 'deleted')
                    ? 'Ya no existe: vídeo borrado'
                    : 'TikTok no lo enseña ahora mismo: ábrelo';
            }

            return null;
        }
        $autor = is_array($i['author'] ?? null) ? $i['author'] : [];

        return [
            'autor'     => trim(($autor['nickname'] ?? '') . (! empty($autor['uniqueId']) ? ' (@' . $autor['uniqueId'] . ')' : '')),
            'texto'     => $i['desc'] ?? '',
            'publicado' => ! empty($i['createTime']) ? date('Y-m-d', (int) $i['createTime']) : '',
            'duracion'  => (int) ($i['video']['duration'] ?? 0),
            'imagen'    => $i['video']['cover'] ?? $i['imagePost']['cover']['imageURL']['urlList'][0] ?? '',
        ];
    }

    private function x(array $m): ?array
    {
        if (! preg_match('/^(.*) (?:on|en) (?:X|Twitter)\b/su', $m['og:title'] ?? '', $x) || $x[1] === 'X') { // «X on X»: borrado
            return null;
        }

        return ['autor' => $x[1], 'texto' => $m['og:description'] ?? '', 'imagen' => $m['og:image'] ?? ''];
    }

    private function xEmbed(string $url): ?array
    {
        $r = $this->bajar('https://publish.twitter.com/oembed?omit_script=1&url=' . urlencode(strtok($url, '?')), 200_000);
        if ($r['codigo'] === 404 && str_contains($url, '/status/')) {
            $this->motivo = 'Ya no existe: publicación borrada o privada';
        }
        $j = json_decode($r['cuerpo'], true);
        if (empty($j['html']) || ! preg_match('~<p[^>]*>(.*?)</p>~s', $j['html'], $x)) {
            return null;
        }

        return [
            'autor' => trim(($j['author_name'] ?? '') . ' (@' . basename($j['author_url'] ?? '') . ')'),
            'texto' => html_entity_decode(strip_tags(str_replace('<br>', "\n", $x[1])), ENT_QUOTES | ENT_HTML5),
        ];
    }

    // ------------------------------------------------------------------- ayudas

    /** Metadatos de la cabecera, en minúsculas y sin entidades; gana el primero. */
    private function metas(string $html): array
    {
        if (! mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
        }
        $sal = [];
        preg_match_all('/<meta\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*+>/i', $html, $m);
        foreach ($m[0] as $t) {
            if (preg_match('/(?:property|name)\s*=\s*["\']([^"\']+)/i', $t, $k) && preg_match('/content\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $t, $v)) {
                $valor = trim(html_entity_decode($v[1] !== '' ? $v[1] : ($v[2] ?? ''), ENT_QUOTES | ENT_HTML5));
                if ($valor !== '') {
                    $sal[strtolower($k[1])] ??= $valor;
                }
            }
        }
        if (preg_match('~<title[^>]*>(.*?)</title>~is', $html, $t)) {
            $sal['title'] = trim(html_entity_decode($t[1], ENT_QUOTES | ENT_HTML5));
        }

        return $sal;
    }

    /** La primera línea con palabras, sin los hashtags del final. */
    private function primeraLinea(string $s): string
    {
        foreach (preg_split('/\R/u', $s) ?: [] as $l) {
            $l = trim((string) preg_replace('/(?:\s*#[\p{L}\p{N}_]+)+\s*$/u', '', $l));
            if (preg_match('/\p{L}{2}/u', $l)) {
                return $l;
            }
        }

        return '';
    }

    private function recortar(string $s, int $max, bool $saltos = false): ?string
    {
        $s = trim((string) preg_replace($saltos ? '/[^\S\n]+/u' : '/\s+/u', ' ', str_replace("\r", '', html_entity_decode($s, ENT_QUOTES | ENT_HTML5))));

        return $s === '' ? null : (mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s);
    }

    private function absoluta(string $url, string $base): string
    {
        if (preg_match('~^https?://~i', $url)) {
            return $url;
        }
        $p = parse_url($base);
        if (str_starts_with($url, '//')) {
            return $p['scheme'] . ':' . $url;
        }

        return $p['scheme'] . '://' . $p['host'] . ($url[0] === '/' ? $url : preg_replace('~[^/]*$~', '', $p['path'] ?? '/') . $url);
    }

    /** Copia reducida en webp; null si no se puede (no es motivo para fallar). */
    private function copiarImagen(string $url, string $huella): ?string
    {
        try {
            $r   = $this->bajar($url, self::MAX_IMAGEN);
            $dim = $r['codigo'] < 400 ? @getimagesizefromstring($r['cuerpo']) : false;
            if (! $dim || $dim[0] * $dim[1] > 40_000_000 || ! ($im = @imagecreatefromstring($r['cuerpo']))) {
                return null;
            }
            $escala = min(1, 480 / $dim[0], 640 / $dim[1]);
            $ancho  = max(1, (int) round($dim[0] * $escala));
            $alto   = max(1, (int) round($dim[1] * $escala));
            $sal    = imagecreatetruecolor($ancho, $alto);
            imagefill($sal, 0, 0, imagecolorallocate($sal, 255, 255, 255));
            imagecopyresampled($sal, $im, 0, 0, 0, 0, $ancho, $alto, $dim[0], $dim[1]);

            $carpeta = FCPATH . self::CARPETA;
            if (! is_dir($carpeta) && ! @mkdir($carpeta, 0775, true)) {
                log_message('error', 'EnlacesInfo: no se pudo crear {c}', ['c' => $carpeta]);

                return null;
            }

            return imagewebp($sal, $carpeta . '/' . $huella . '.webp', 72) ? $huella . '.webp' : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Bytes de una imagen por su URL directa (para Inspiración), con las mismas
     * protecciones que el resto de lecturas.
     *
     * @throws \RuntimeException
     */
    public function descargarImagen(string $url, int $max): string
    {
        $r = $this->bajar($url, $max);
        if ($r['codigo'] >= 400 || $r['cuerpo'] === '') {
            throw new \RuntimeException('La web no la entrega (código ' . $r['codigo'] . ').');
        }

        return $r['cuerpo'];
    }

    /**
     * GET siguiendo redirecciones a mano: en cada salto se comprueba que el
     * destino sea una web pública, para que una URL guardada no pueda hacer que
     * el servidor consulte su propia red.
     *
     * @return array{codigo: int, url: string, tipo: string, cuerpo: string}
     */
    private function bajar(string $url, int $max, array $cabeceras = [], string $idioma = 'es-ES,es;q=0.9,en;q=0.7'): array
    {
        for ($salto = 0; $salto < 8; $salto++) {
            $p      = parse_url($url);
            $esq    = strtolower($p['scheme'] ?? '');
            $host   = $p['host'] ?? '';
            $puerto = $p['port'] ?? ($esq === 'https' ? 443 : 80);
            if (! in_array($esq, ['http', 'https'], true) || $host === '' || ! in_array($puerto, [80, 443], true)) {
                throw new \RuntimeException('dirección no admitida');
            }
            $ip = gethostbynamel($host)[0] ?? '';
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException('el dominio no existe o no es público');
            }

            $cuerpo = '';
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_RESOLVE        => ["$host:$puerto:$ip"],
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 6,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_ENCODING       => '',
                CURLOPT_USERAGENT      => self::AGENTE,
                CURLOPT_HTTPHEADER     => ['Accept-Language: ' . $idioma, ...$cabeceras],
                CURLOPT_WRITEFUNCTION  => static function ($c, $trozo) use (&$cuerpo, $max) {
                    $cuerpo .= $trozo;

                    return strlen($cuerpo) > $max ? 0 : strlen($trozo); // 0 = cortar
                },
            ]);
            curl_exec($c);
            $error   = curl_errno($c);
            $codigo  = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            $destino = (string) curl_getinfo($c, CURLINFO_REDIRECT_URL);
            $tipo    = strtolower((string) curl_getinfo($c, CURLINFO_CONTENT_TYPE));
            if ($error && $error !== CURLE_WRITE_ERROR) {
                throw new \RuntimeException('no responde: ' . curl_strerror($error));
            }
            if ($codigo < 300 || $codigo >= 400 || $destino === '') {
                return ['codigo' => $codigo, 'url' => $url, 'tipo' => $tipo, 'cuerpo' => $cuerpo];
            }
            $url = $destino;
        }
        throw new \RuntimeException('demasiadas redirecciones');
    }
}
