<?php

namespace App\Services;

/**
 * Puerta de entrada de enlaces nuevos a Enlaces, común a la importación del
 * export de Telegram (Enlaces::importarUpload) y al bot Braintogram: limpia la
 * URL, salta imágenes y duplicados, y deja el enlace sin título para que la
 * rueda de EnlacesPropuestas (leer web → IA → Descubre) lo prepare.
 */
class EnlacesEntrada
{
    private const TRACKING = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'mc_cid', 'mc_eid', 'igshid', 'si', 'mibextid'];

    private const IMAGENES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'tif', 'tiff', 'heic', 'heif', 'avif', 'ico'];

    /** Quita parámetros de tracking comunes y normaliza la URL. */
    public static function limpiarUrl(string $url): string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $parts = parse_url($url);
        if (! $parts || empty($parts['scheme']) || empty($parts['host'])) {
            return $url;
        }

        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
            foreach (self::TRACKING as $k) {
                unset($query[$k]);
            }
        }

        return $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ($parts['path'] ?? '/')
            . ($query ? ('?' . http_build_query($query)) : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    public static function esImagenUrl(string $url): bool
    {
        $path = rtrim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');

        return $path !== '' && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::IMAGENES, true);
    }

    /**
     * URLs de un mensaje de Telegram (message / channel_post): las escritas
     * en el texto (entidad `url`) y las escondidas tras un texto (`text_link`).
     * Los offset de Telegram cuentan en UTF-16, de ahí la conversión.
     *
     * @return list<string> sin repetir, en orden de aparición
     */
    public static function urlsDeMensaje(array $mensaje): array
    {
        $texto     = (string) ($mensaje['text'] ?? $mensaje['caption'] ?? '');
        $entidades = $mensaje['entities'] ?? $mensaje['caption_entities'] ?? [];
        $utf16     = $texto !== '' ? mb_convert_encoding($texto, 'UTF-16LE', 'UTF-8') : '';

        $urls = [];
        foreach (is_array($entidades) ? $entidades : [] as $e) {
            $tipo = $e['type'] ?? '';
            if ($tipo === 'text_link' && ! empty($e['url'])) {
                $urls[] = (string) $e['url'];
            } elseif ($tipo === 'url' && $utf16 !== '') {
                $trozo = substr($utf16, 2 * (int) ($e['offset'] ?? 0), 2 * (int) ($e['length'] ?? 0));
                $urls[] = mb_convert_encoding($trozo, 'UTF-8', 'UTF-16LE');
            }
        }
        // Sin entidades (p. ej. un mensaje reenviado raro): a buscarlas en el texto
        if (! $urls && preg_match_all('~https?://[^\s<>"]+~iu', $texto, $m)) {
            $urls = array_map(static fn ($u) => rtrim($u, '.,;:!?)»”\''), $m[0]);
        }

        // Los enlaces a la propia web (el «Revisar: …» de las respuestas del bot) no son enlaces que guardar
        $propio = preg_replace('~^https?://~i', '', rtrim((string) config('App')->baseURL, '/'));

        $sal = [];
        foreach ($urls as $u) {
            $u = trim($u);
            if ($u === '') {
                continue;
            }
            if (! preg_match('~^[a-z][a-z0-9+.-]*://~i', $u)) {
                $u = 'https://' . $u; // Telegram marca «ejemplo.com/algo» como url sin esquema
            }
            if ($propio !== '' && stripos(preg_replace('~^https?://~i', '', $u) . '/', $propio . '/') === 0) {
                continue;
            }
            $sal[$u] = true;
        }

        return array_keys($sal);
    }

    /**
     * El texto del mensaje sin las URLs: lo que la persona escribió junto al
     * enlace, que va a «Notas» (`extra`) y la IA lo lee al proponer.
     */
    public static function notasDeMensaje(array $mensaje, array $urls): string
    {
        $texto = (string) ($mensaje['text'] ?? $mensaje['caption'] ?? '');
        foreach ($urls as $u) {
            $texto = str_replace([$u, preg_replace('~^https://~i', '', $u)], ' ', $texto);
        }

        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /**
     * Guarda un enlace (o encuentra el que ya había).
     *
     * @return array{estado: 'nuevo'|'duplicado'|'imagen'|'error', id: ?int, url: string}
     */
    public function guardar(string $url, ?string $fecha = null, string $notas = ''): array
    {
        $url = self::limpiarUrl($url);
        if (self::esImagenUrl($url)) {
            return ['estado' => 'imagen', 'id' => null, 'url' => $url];
        }

        $db  = \Config\Database::connect();
        $hay = $db->table('enlaces_items')->select('id')->where('url', $url)->get(1)->getRowArray();
        if ($hay) {
            return ['estado' => 'duplicado', 'id' => (int) $hay['id'], 'url' => $url];
        }

        $data = ['url' => $url, 'fecha' => $fecha ?: date('Y-m-d')];
        if ($notas !== '') {
            $data['extra'] = $notas;
        }
        if (! $db->table('enlaces_items')->insert($data)) {
            $err = $db->error();
            log_message('error', 'EnlacesEntrada: {url} :: {code} {msg}', ['url' => $url, 'code' => $err['code'] ?? '-', 'msg' => $err['message'] ?? '?']);

            return ['estado' => 'error', 'id' => null, 'url' => $url];
        }

        return ['estado' => 'nuevo', 'id' => (int) $db->insertID(), 'url' => $url];
    }
}
