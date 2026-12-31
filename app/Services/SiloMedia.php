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
     * Lo que se puede ver de una pieza, en el orden de sus ficheros.
     *
     * @return list<array{id: int, nombre: string, video: bool, resumen: bool, bytes: int}>
     */
    public function deLaPieza(string $idNegocio, array $ficheros): array
    {
        $out = [];
        foreach ($ficheros as $f) {
            $ruta = $this->ruta($idNegocio, $f['nombre'], $f['tipo']);
            if ($ruta === null) {
                continue;
            }
            $video = $f['tipo'] === 'video';
            $out[] = [
                'id'      => (int) $f['id'],
                'nombre'  => $f['nombre'],
                'video'   => $video,
                'resumen' => $video && $this->ruta($idNegocio, $f['nombre'], 'video', true) !== null,
                'bytes'   => (int) filesize($ruta),
            ];
        }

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
