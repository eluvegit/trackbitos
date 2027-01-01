<?php

namespace App\Services;

/**
 * Copias web de las fotos y vídeos de Silo (las hace silo-conversion/ en el
 * PC: AVIF y AV1 a 720p). No hay tabla: la relación con el catálogo es la
 * propia ruta, `<id_negocio>/<nombre del fichero>` + sufijo.
 *
 *   fotos/260124/DSC01.jpg.avif
 *   videos/254/Viaje.mp4.webm           (completo)
 *   videos/254/Viaje.mp4.resumen.webm   (1 min, solo los de más de 5 min)
 *   fotos/260124/indice.json            (medidas, fecha, color y duración)
 *
 * Viven bajo writable/, fuera de public/: solo se sirven con sesión de
 * admin (Silo\Web::media). En local, `silo.rutaFotos` y `silo.rutaVideos`
 * del .env apuntan a las carpetas del PC para no duplicarlas.
 */
class SiloMedia
{
    /** Trozo máximo por petición de vídeo: el navegador va pidiendo más. */
    public const TROZO = 4 * 1024 * 1024;

    private string $fotos;
    private string $videos;

    public function __construct(?string $fotos = null, ?string $videos = null)
    {
        $this->fotos  = rtrim($fotos ?? (env('silo.rutaFotos') ?: WRITEPATH . 'silo-web/fotos'), '/\\');
        $this->videos = rtrim($videos ?? (env('silo.rutaVideos') ?: WRITEPATH . 'silo-web/videos'), '/\\');
    }

    /** Ruta en disco de la copia, o null si no está subida. */
    public function ruta(string $idNegocio, string $nombre, string $tipo, bool $resumen = false): ?string
    {
        // Los nombres vienen del disco del usuario: nada que se salga de su carpeta.
        if (! preg_match('/^\w+$/', $idNegocio) || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)|\0#', $nombre)) {
            return null;
        }

        $ruta = match ($tipo) {
            'foto'  => "{$this->fotos}/{$idNegocio}/{$nombre}.avif",
            'video' => "{$this->videos}/{$idNegocio}/{$nombre}" . ($resumen ? '.resumen.webm' : '.webm'),
            default => null,
        };

        return $ruta !== null && is_file($ruta) ? $ruta : null;
    }

    /**
     * Cambia cuando se vuelve a subir la copia. Va en su URL (?v=) porque el
     * navegador la guarda un año: sin esto, una foto retocada con el mismo
     * nombre seguiría saliendo como antes.
     *
     * Detrás lleva `&k=`, la clave con la que Silo\Web::media la encuentra sin
     * abrir la base de datos: Hostinger solo deja 20 conexiones nuevas por
     * segundo, y una carpeta pide decenas de fotos de golpe.
     */
    public function version(string $idNegocio, string $nombre, string $tipo): string
    {
        $ruta = $this->ruta($idNegocio, $nombre, $tipo);

        return $ruta === null ? '' : base_convert((string) filemtime($ruta), 10, 36) . '&k=' . self::clave($idNegocio, $nombre, $tipo);
    }

    public static function clave(string $idNegocio, string $nombre, string $tipo): string
    {
        return rtrim(strtr(base64_encode("{$idNegocio}/{$tipo}/{$nombre}"), '+/', '-_'), '=');
    }

    /** Lo contrario de clave(). No da permiso de nada: la ruta la sigue validando ruta().
     *
     * @return array{0: string, 1: string, 2: string}|null id de negocio, nombre y tipo
     */
    public static function abrirClave(string $clave): ?array
    {
        $partes = explode('/', (string) base64_decode(strtr($clave, '-_', '+/'), true), 3);

        return count($partes) === 3 ? [$partes[0], $partes[2], $partes[1]] : null;
    }

    /** Lo que sabe `indice.json` de cada copia; vacío si aún no está subido. */
    private function indice(string $idNegocio): array
    {
        $ruta = "{$this->fotos}/{$idNegocio}/indice.json";

        return preg_match('/^\w+$/', $idNegocio) && is_file($ruta)
            ? (json_decode((string) file_get_contents($ruta), true) ?: [])
            : [];
    }

    /**
     * Resumen de una carpeta para la galería de entrada, sacado de su índice:
     * cuántas hay, la portada (la foto con más color que no sea muy oscura ni
     * muy clara) y, si la hay, una hecha tal día como hoy ($mesDia, 'mm-dd').
     */
    public function portada(string $idNegocio, string $mesDia): ?array
    {
        $indice = $this->indice($idNegocio);
        if ($indice === []) {
            return null;
        }

        $out      = ['nombre' => null, 'video' => true, 'w' => 3, 'h' => 2, 'color' => null, 'dura' => 0, 'fotos' => 0, 'videos' => 0, 'hoy' => null];
        $mejor    = -INF;
        $mejorHoy = -60;   // por debajo son documentos escaneados o fotos negras
        foreach ($indice as $nombre => $d) {
            $nombre = (string) $nombre;   // si fuera todo cifras, PHP lo daría como número
            if (isset($d['d'])) {
                $out['videos']++;
                if ($out['nombre'] === null) {
                    $out = ['nombre' => $nombre, 'w' => $d['w'], 'h' => $d['h'], 'dura' => (int) $d['d']] + $out;
                }
                continue;
            }
            $out['fotos']++;
            $nota = self::viveza($d['c'] ?? '#000000');
            if ($nota > $mejor) {
                $mejor = $nota;
                $out   = ['nombre' => $nombre, 'video' => false, 'w' => $d['w'], 'h' => $d['h'], 'color' => $d['c'] ?? null] + $out;
            }
            if (substr((string) ($d['f'] ?? ''), 5, 5) === $mesDia && substr($d['f'], 0, 4) !== date('Y') && $nota > $mejorHoy) {
                $mejorHoy   = $nota;
                $out['hoy'] = ['nombre' => $nombre, 'anio' => substr($d['f'], 0, 4), 'color' => $d['c'] ?? null];
            }
        }

        return $out;
    }

    /** Color medio «#rrggbb» → nota: más saturado es mejor, y se castiga lo muy oscuro o quemado. */
    private static function viveza(string $color): int
    {
        [$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
        $luz = ($r + $g + $b) / 3;

        return (int) (max($r, $g, $b) - min($r, $g, $b) - 2 * max(0, 75 - $luz) - 2 * max(0, $luz - 190));
    }

    /**
     * Lo que se puede ver de una pieza, por fecha y con lo que no la tiene al
     * final. Sin índice salen todas como «sin fecha» y en 3:2.
     *
     * @return list<array{id: int, nombre: string, video: bool, resumen: bool, bytes: int, v: string, w: int, h: int, fecha: ?string, color: ?string, dura: int}>
     */
    public function deLaPieza(string $idNegocio, array $ficheros): array
    {
        $out    = [];
        $indice = $this->indice($idNegocio);
        foreach ($ficheros as $f) {
            $ruta = $this->ruta($idNegocio, $f['nombre'], $f['tipo']);
            if ($ruta === null) {
                continue;
            }
            $video = $f['tipo'] === 'video';
            $dato  = $indice[$f['nombre']] ?? [];
            $out[] = [
                'id'      => (int) $f['id'],
                'nombre'  => $f['nombre'],
                'video'   => $video,
                'resumen' => $video && $this->ruta($idNegocio, $f['nombre'], 'video', true) !== null,
                'bytes'   => (int) filesize($ruta),
                'v'       => $this->version($idNegocio, $f['nombre'], $f['tipo']),
                'w'       => (int) ($dato['w'] ?? 0) ?: 3,
                'h'       => (int) ($dato['h'] ?? 0) ?: 2,
                'fecha'   => $dato['f'] ?? null,
                'color'   => $dato['c'] ?? null,
                'dura'    => (int) ($dato['d'] ?? 0),
            ];
        }
        usort($out, static fn ($a, $b) => [$a['fecha'] === null, $a['fecha'], $a['nombre']] <=> [$b['fecha'] === null, $b['fecha'], $b['nombre']]);

        return $out;
    }

    /**
     * Cabecera Range → [desde, hasta] ya recortado a TROZO; null si no hay
     * rango que atender y false si pide algo fuera del fichero (416).
     *
     * @return array{0: int, 1: int}|false|null
     */
    public static function rango(string $cabecera, int $total): array|false|null
    {
        if (! preg_match('/^bytes=(\d*)-(\d*)$/', trim($cabecera), $m) || ($m[1] === '' && $m[2] === '')) {
            return null;
        }
        if ($m[1] === '') {                                   // bytes=-500: los últimos 500
            $desde = max(0, $total - (int) $m[2]);
            $hasta = $total - 1;
        } else {
            $desde = (int) $m[1];
            $hasta = $m[2] === '' ? $total - 1 : min((int) $m[2], $total - 1);
        }
        if ($desde >= $total || $hasta < $desde) {
            return false;
        }

        return [$desde, min($hasta, $desde + self::TROZO - 1)];
    }
}
