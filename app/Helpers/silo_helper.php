<?php

/**
 * Helpers de presentación para las vistas de Silo — formateo, no lógica de
 * dominio (eso vive en SiloService). Cargado explícitamente por
 * App\Controllers\Silo\Web, no globalmente.
 */

if (!function_exists('silo_formatear_tamano')) {
    function silo_formatear_tamano(?int $bytes): string
    {
        if (!$bytes) {
            return '—';
        }
        if ($bytes >= 1_000_000_000_000) {
            return number_format($bytes / 1_000_000_000_000, 2) . ' TB';
        }
        if ($bytes >= 1_000_000_000) {
            return number_format($bytes / 1_000_000_000, 2) . ' GB';
        }

        return number_format($bytes / 1_000_000, 1) . ' MB';
    }
}

if (!function_exists('silo_tamano_corto')) {
    /**
     * Tamaño en una sola pieza corta para las tarjetas de unidad
     * (`/silo/unidades`), donde no cabe "51.66 GB": GB sin decimales, TB
     * con uno como mucho. El dato preciso va en el `title` con
     * silo_formatear_tamano().
     */
    function silo_tamano_corto(?int $bytes): string
    {
        if (!$bytes || $bytes <= 0) {
            return '0';
        }
        if ($bytes >= 1_000_000_000_000) {
            return rtrim(rtrim(number_format($bytes / 1_000_000_000_000, 1), '0'), '.') . ' TB';
        }
        if ($bytes >= 1_000_000_000) {
            return round($bytes / 1_000_000_000) . ' GB';
        }

        return max(1, (int) round($bytes / 1_000_000)) . ' MB';
    }
}

if (!function_exists('silo_capacidad_partes')) {
    /**
     * Igual que silo_formatear_tamano() pero separado en {valor, unidad}
     * para pintar el número grande y la unidad pequeña en la tarjeta de
     * unidad (`/silo/unidades`). Sin capacidad conocida, valor = '—'.
     *
     * @return array{valor: string, unidad: string}
     */
    function silo_capacidad_partes(?int $bytes): array
    {
        if (!$bytes) {
            return ['valor' => '—', 'unidad' => ''];
        }
        if ($bytes >= 1_000_000_000_000) {
            return ['valor' => number_format($bytes / 1_000_000_000_000, 2), 'unidad' => 'TB'];
        }
        if ($bytes >= 1_000_000_000) {
            return ['valor' => number_format($bytes / 1_000_000_000, 2), 'unidad' => 'GB'];
        }

        return ['valor' => number_format($bytes / 1_000_000, 1), 'unidad' => 'MB'];
    }
}

if (!function_exists('silo_capacidad_formulario')) {
    /**
     * Igual dato que silo_capacidad_partes() pero en bruto para prellenar
     * el formulario de alta/edición de unidad: valor sin separador de
     * miles ni ceros sobrantes, y unidad en minúscula ('gb'/'tb') para que
     * cuadre con el <select> de capacidad_unidad. TB solo a partir de 1TB
     * (discos grandes); todo lo demás en GB — un USB de 64GB nunca debería
     * forzarse a "0.064 TB".
     *
     * @return array{valor: string, unidad: string}
     */
    function silo_capacidad_formulario(?int $bytes): array
    {
        if (!$bytes) {
            return ['valor' => '', 'unidad' => 'gb'];
        }

        if ($bytes >= 1_000_000_000_000) {
            $valor  = $bytes / 1_000_000_000_000;
            $unidad = 'tb';
        } else {
            $valor  = $bytes / 1_000_000_000;
            $unidad = 'gb';
        }

        return [
            'valor'  => rtrim(rtrim(number_format($valor, 3, '.', ''), '0'), '.'),
            'unidad' => $unidad,
        ];
    }
}

if (!function_exists('silo_fecha_humana')) {
    function silo_fecha_humana(?string $fecha): string
    {
        if (!$fecha) {
            return 'sin fecha';
        }
        $ts = strtotime($fecha);
        if ($ts === false) {
            return $fecha;
        }
        $meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

        return (int) date('j', $ts) . ' ' . $meses[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }
}

if (!function_exists('silo_descripcion_carpeta')) {
    /**
     * Parte legible del nombre de carpeta: quita del principio el ID de
     * negocio y el token de fecha, deja categoría + elementos. Espera el
     * array de la pieza (usa nombre_carpeta e id_negocio).
     */
    function silo_descripcion_carpeta(array $pieza): string
    {
        $nombre = trim((string) ($pieza['nombre_carpeta'] ?? ''));
        if ($nombre === '') {
            return '';
        }

        $partes = preg_split('/\s+/', $nombre);
        $id     = (string) ($pieza['id_negocio'] ?? '');

        if (isset($partes[0]) && ($partes[0] === $id || ctype_digit($partes[0]))) {
            array_shift($partes);
        }
        if (isset($partes[0]) && (ctype_digit($partes[0]) || $partes[0] === 'sinfecha')) {
            array_shift($partes);
        }

        return implode(' ', $partes);
    }
}

if (!function_exists('silo_proxy_url')) {
    /**
     * URL servible de un proxy: los reales (generados por el agente `.py`,
     * `silo_proxies.url` = ruta relativa a la raíz pública, p.ej.
     * "assets/silo/proxies/3/foto-0.webp") necesitan base_url(); los
     * simulados de antes de 2026-09-26 (URL absoluta a picsum.photos, hasta
     * que un reescaneo los sustituya) ya son servibles tal cual. Sin esto,
     * base_url() les añadiría el dominio por delante y los rompería durante
     * la transición. Lleva ?v= con la fecha del fichero: al regenerarse
     * conserva el nombre y el navegador seguiría enseñando la de antes.
     */
    function silo_proxy_url(string $url): string
    {
        return preg_match('#^https?://#i', $url) ? $url : base_url($url) . '?v=' . (int) @filemtime(FCPATH . $url);
    }
}

if (!function_exists('silo_titulo_categoria')) {
    /**
     * Categoría en estilo Título ("recuerdos" -> "Recuerdos"), escrita como
     * se escribiera. Se usa al guardar (SiloService::nombreVocabulario) y
     * al pintar, así las que aún estén guardadas en minúsculas salen bien
     * igualmente.
     */
    function silo_titulo_categoria(string $nombre): string
    {
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $nombre));

        return mb_convert_case($nombre, MB_CASE_TITLE, 'UTF-8');
    }
}

if (!function_exists('silo_icono_vocabulario')) {
    function silo_icono_vocabulario(string $tipo): string
    {
        return match ($tipo) {
            'persona'   => 'bi-person-fill',
            'lugar'     => 'bi-geo-alt-fill',
            'evento'    => 'bi-calendar-event',
            'categoria' => 'bi-collection-fill',
            'tema'      => 'bi-folder2',
            default     => 'bi-tag-fill',
        };
    }
}

if (!function_exists('silo_badges_carpeta')) {
    /**
     * Nombre de carpeta como badges. Delante de la categoría va el año (gris
     * claro, letras negras). Las personas van solo con icono + nombre (sin
     * fondo); el lugar y el tema con fondo gris claro; la categoría con
     * fondo ámbar. Con $enBloques la galería saca un tipo de vocabulario por
     * línea (categoría, tema, lugar, personas); sin él (listado) va todo en
     * la misma línea, envolviendo. Espera la pieza con `categoria_nombre`,
     * `fecha`/`id_negocio` y `atributos` [{tipo, nombre}] ya resueltos
     * (SiloPiezaModel los adjunta).
     */
    function silo_badges_carpeta(array $pieza, bool $enBloques = false): string
    {
        // Año (de la fecha; si no, de los 2 primeros dígitos del ID de
        // negocio AAnnnn) como chip gris claro con letras negras, delante de
        // la categoría.
        $anio = '';
        if (preg_match('/^(\d{4})-/', (string) ($pieza['fecha'] ?? ''), $mm)) {
            $anio = $mm[1];
        } elseif (preg_match('/^(\d{2})\d{4}$/', (string) ($pieza['id_negocio'] ?? ''), $mm)) {
            $anio = '20' . $mm[1];
        }
        $anioBadge = $anio !== ''
            ? '<span class="badge text-bg-light border fw-normal me-1" title="Año">' . esc($anio) . '</span>'
            : '';

        $porTipo = [];

        $cat = silo_titulo_categoria((string) ($pieza['categoria_nombre'] ?? ''));
        if ($cat !== '' && strtolower($cat) !== 'sin_clasificar') {
            $porTipo['categoria'][] = $cat;
        }
        foreach ($pieza['atributos'] ?? [] as $a) {
            $porTipo[(string) $a['tipo']][] = (string) $a['nombre'];
        }

        if ($porTipo === []) {
            return $anioBadge . '<span class="badge text-bg-secondary fw-normal">'
                . '<i class="bi bi-folder2 me-1"></i>sin clasificar</span>';
        }

        // Clase del badge por tipo; '' = sin fondo, solo icono + nombre.
        $clasePorTipo = [
            'categoria' => 'text-bg-warning',
            'evento'    => 'text-bg-info',
            'lugar'     => 'bg-secondary-subtle text-secondary-emphasis border',
            'persona'   => '',
            'tema'      => 'text-bg-light border',
        ];
        // Orden de las líneas; los tipos no listados van al final.
        $orden = ['categoria', 'evento', 'tema', 'lugar', 'persona'];
        $tipos = array_merge(
            array_values(array_intersect($orden, array_keys($porTipo))),
            array_values(array_diff(array_keys($porTipo), $orden)),
        );

        // El año va pegado a la categoría; si la pieza no tiene categoría,
        // suelto al principio.
        $anioPendiente = $anioBadge;
        if ($anioPendiente !== '' && !in_array('categoria', $tipos, true)) {
            $salida = $enBloques
                ? '<span class="d-block mt-1">' . $anioPendiente . '</span>'
                : $anioPendiente;
            $anioPendiente = '';
        } else {
            $salida = '';
        }

        foreach ($tipos as $tipo) {
            $icono = silo_icono_vocabulario($tipo);
            $clase = $clasePorTipo[$tipo] ?? 'text-bg-secondary';
            $trozos = '';
            if ($tipo === 'categoria' && $anioPendiente !== '') {
                $trozos .= $anioPendiente;
                $anioPendiente = '';
            }
            foreach ($porTipo[$tipo] as $nombre) {
                // La temática puede llevar al final la etiqueta de contenido
                // "(Fotos + Vídeos + Montajes)": se saca como badges de color
                // y el badge de tema se queda solo con el texto de delante.
                if ($tipo === 'tema' && ($det = silo_contenido_detectar($nombre)) !== null) {
                    if ($det['base'] !== '') {
                        $trozos .= '<span class="badge ' . $clase . ' fw-normal me-1">'
                            . '<i class="bi ' . $icono . ' me-1"></i>'
                            . esc($det['base']) . '</span>';
                    }
                    $trozos .= silo_badges_contenido($nombre);
                    continue;
                }

                if ($clase === '') {
                    // Mismo tamaño que los badges (.badge => font-size .75em),
                    // pero sin fondo ni relleno: solo icono + nombre.
                    $trozos .= '<span class="badge fw-normal bg-transparent text-body p-0 me-2 text-nowrap">'
                        . '<i class="bi ' . $icono . ' me-1"></i>'
                        . esc($nombre) . '</span>';
                } else {
                    $trozos .= '<span class="badge ' . $clase . ' fw-normal me-1">'
                        . '<i class="bi ' . $icono . ' me-1"></i>'
                        . esc($nombre) . '</span>';
                }
            }
            $salida .= $enBloques
                ? '<span class="d-block mt-1 silo-bloque-' . esc($tipo, 'attr') . '">' . $trozos . '</span>'
                : $trozos;
        }

        return trim($salida);
    }
}

if (!function_exists('silo_contenido_detectar')) {
    /**
     * Núcleo compartido: dado un nombre de unidad / temática, separa la
     * "etiqueta de contenido" del paréntesis final ("Viajes 2019 (Fotos +
     * Vídeos)") en {base, claves}. `claves` es un subconjunto ordenado de
     * ['fotos', 'videos', 'montajes'] (sin duplicados). Devuelve null si no
     * hay un paréntesis final o si dentro hay algo que no sean esas tres
     * palabras (singular o plural, sin distinguir tildes/mayúsculas).
     *
     * @return array{base: string, claves: string[]}|null
     */
    function silo_contenido_detectar(?string $nombre): ?array
    {
        $nombre = trim((string) $nombre);
        if ($nombre === '') {
            return null;
        }

        // Solo el ÚLTIMO paréntesis y solo si cierra el nombre: "base (…)".
        if (!preg_match('/^(.*?)\s*\(([^()]+)\)\s*$/u', $nombre, $m)) {
            return null;
        }

        $normali = static function (string $s): string {
            return strtr(strtolower(trim($s)), [
                'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
                'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
            ]);
        };
        // Singular y plural valen; cualquier otra palabra -> no es etiqueta
        // de contenido y se deja el nombre intacto.
        $mapa = [
            'foto' => 'fotos', 'fotos' => 'fotos',
            'video' => 'videos', 'videos' => 'videos',
            'montaje' => 'montajes', 'montajes' => 'montajes',
        ];

        // Separadores admitidos entre palabras: "+", ",", "&", " y ", " e ".
        $trozos = preg_split('/\s*[+,&]\s*|\s+y\s+|\s+e\s+/iu', $m[2]) ?: [];

        $presentes = [];
        foreach ($trozos as $trozo) {
            if (trim($trozo) === '') {
                continue;
            }
            $clave = $mapa[$normali($trozo)] ?? null;
            if ($clave === null) {
                return null;
            }
            $presentes[$clave] = true;
        }
        if ($presentes === []) {
            return null;
        }

        $claves = array_values(array_filter(
            ['fotos', 'videos', 'montajes'],
            static fn ($c) => isset($presentes[$c]),
        ));

        return ['base' => trim($m[1]), 'claves' => $claves];
    }
}

if (!function_exists('silo_badges_contenido')) {
    /**
     * Solo los badges de la etiqueta de contenido ("" si el nombre no la
     * lleva) — para poder colocarlos en su propia línea, aparte del nombre.
     * Colores propios (clases `silo-badge-*` en _estilos_nivel.php): tinte
     * suave + texto vivo que SÍ se lee en el tema oscuro fijo de la app —
     * los tonos `*-subtle` de Bootstrap quedaban casi negros y no se veían.
     * Devuelve HTML — echar SIN esc().
     */
    function silo_badges_contenido(?string $nombre): string
    {
        $det = silo_contenido_detectar($nombre);

        return $det === null ? '' : silo_badges_contenido_claves($det['claves']);
    }
}

if (!function_exists('silo_badges_contenido_claves')) {
    /**
     * Igual que silo_badges_contenido() pero partiendo de las claves ya
     * resueltas (subconjunto de ['fotos', 'videos', 'montajes']) en vez del
     * nombre con paréntesis. Lo usan los listados de «Datos que faltan», que
     * trabajan con las claves detectadas/declaradas directamente. Siempre en
     * el orden fotos → vídeos → montajes. Devuelve HTML — echar SIN esc().
     *
     * @param string[] $claves
     */
    function silo_badges_contenido_claves(array $claves): string
    {
        $estilos = [
            'fotos'    => ['silo-badge-fotos', 'bi-image', 'Fotos'],
            'videos'   => ['silo-badge-videos', 'bi-camera-video', 'Vídeos'],
            'montajes' => ['silo-badge-montajes', 'bi-film', 'Montajes'],
        ];

        $badges = '';
        foreach (['fotos', 'videos', 'montajes'] as $clave) {
            if (!in_array($clave, $claves, true)) {
                continue;
            }
            [$clase, $icono, $texto] = $estilos[$clave];
            $badges .= '<span class="badge fw-normal silo-badge-contenido ' . $clase . ' me-1">'
                . '<i class="bi ' . $icono . ' me-1"></i>' . $texto . '</span>';
        }

        return $badges;
    }
}

if (!function_exists('silo_contenido_combo_label')) {
    /**
     * Texto legible de una clave de combinación del subfiltro de «Datos que
     * faltan» ('fotos+videos' -> "Fotos + Vídeos", '' -> "Sin detectar").
     */
    function silo_contenido_combo_label(string $combo): string
    {
        if ($combo === '') {
            return 'Sin detectar';
        }

        $nombres = ['fotos' => 'Fotos', 'videos' => 'Vídeos', 'montajes' => 'Montajes'];
        $trozos  = array_map(
            static fn ($c) => $nombres[$c] ?? ucfirst($c),
            explode('+', $combo),
        );

        return implode(' + ', $trozos);
    }
}

if (!function_exists('silo_nombre_sin_contenido')) {
    /**
     * El nombre sin la etiqueta de contenido del final ("Viajes 2019
     * (Fotos + Vídeos)" -> "Viajes 2019"). Si no lleva etiqueta de
     * contenido, el nombre entero. Texto plano — el llamador lo pasa por
     * esc().
     */
    function silo_nombre_sin_contenido(?string $nombre): string
    {
        $det = silo_contenido_detectar($nombre);

        return $det !== null ? $det['base'] : trim((string) $nombre);
    }
}

if (!function_exists('silo_nombre_con_badges')) {
    /**
     * Nombre con la etiqueta de contenido del final ya convertida en badges,
     * todo en una pieza — para los sitios donde el nombre va en línea y
     * puede envolver (cabeceras, tablas). En las tarjetas de ancho fijo usa
     * mejor silo_nombre_sin_contenido() + silo_badges_contenido() en líneas
     * separadas. Devuelve HTML — echar SIN esc().
     */
    function silo_nombre_con_badges(?string $nombre): string
    {
        $badges = silo_badges_contenido($nombre);
        $base   = esc(silo_nombre_sin_contenido($nombre));

        if ($badges === '') {
            return $base;
        }

        return $base !== '' ? $base . ' ' . $badges : $badges;
    }
}

if (!function_exists('silo_icono_unidad')) {
    /**
     * Dibujo (SVG inline, trazo `currentColor`) del tipo físico de una
     * unidad para las tarjetas de `/silo/unidades`: USB, disco interno,
     * disco externo. Sin tipo conocido, icono genérico de Bootstrap Icons.
     * Devuelve HTML crudo — el llamador lo echa sin escapar.
     */
    function silo_icono_unidad(?string $tipo, ?int $tam = null): string
    {
        // Sin $tam: sin width/height/font-size propios, para que el CSS de
        // la página lo ajuste al hueco disponible (tarjetas de
        // /silo/unidades). Con $tam: tamaño fijo en píxeles (selector del
        // modal). `silo-hdd` es la clase compartida de _estilos_nivel.php
        // que tiñe el icono con el acento del nivel que lo envuelve.
        $tamanoAttr = $tam !== null ? ' width="' . $tam . '" height="' . $tam . '"' : '';
        $atributos = $tamanoAttr . ' viewBox="0 0 64 64" fill="none" '
            . 'stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" '
            . 'class="silo-icono-unidad silo-hdd" aria-hidden="true"';

        return match ($tipo) {
            // Pendrive: cuerpo redondeado arriba, conector metálico estrecho
            // abajo con su línea de contacto, piloto como puntito.
            'usb' => "<svg {$atributos}>"
                . '<rect x="20" y="6" width="24" height="34" rx="7"/>'
                . '<rect x="26" y="40" width="12" height="16" rx="2"/>'
                . '<line x1="26" y1="46" x2="38" y2="46"/>'
                . '<circle cx="32" cy="18" r="2.2" fill="currentColor" stroke="none"/>'
                . '</svg>',
            // Disco interno: carcasa plana vista desde arriba, tornillos en
            // las esquinas, etiqueta rectangular y pines de conexión abajo.
            'hdd_interno' => "<svg {$atributos}>"
                . '<rect x="8" y="12" width="48" height="34" rx="4"/>'
                . '<rect x="14" y="18" width="24" height="10" rx="2"/>'
                . '<circle cx="12" cy="16" r="1.6" fill="currentColor" stroke="none"/>'
                . '<circle cx="52" cy="16" r="1.6" fill="currentColor" stroke="none"/>'
                . '<circle cx="12" cy="42" r="1.6" fill="currentColor" stroke="none"/>'
                . '<circle cx="52" cy="42" r="1.6" fill="currentColor" stroke="none"/>'
                . '<line x1="8" y1="50" x2="20" y2="50"/>'
                . '<line x1="24" y1="50" x2="40" y2="50"/>'
                . '</svg>',
            // Disco externo: carcasa redondeada con piloto circular y un
            // cable que sale hacia un conector — lo que lo distingue del
            // interno es justamente el cable.
            'hdd_externo' => "<svg {$atributos}>"
                . '<rect x="10" y="10" width="34" height="34" rx="6"/>'
                . '<circle cx="27" cy="27" r="8"/>'
                . '<circle cx="27" cy="27" r="2" fill="currentColor" stroke="none"/>'
                . '<path d="M44 34 C 50 34, 50 44, 56 44"/>'
                . '<rect x="54" y="40" width="8" height="8" rx="1.5"/>'
                . '</svg>',
            default => '<i class="bi bi-hdd silo-icono-unidad silo-hdd"'
                . ($tam !== null ? ' style="font-size:' . $tam . 'px"' : '')
                . ' aria-hidden="true"></i>',
        };
    }
}

if (!function_exists('silo_icono_tipo')) {
    function silo_icono_tipo(string $tipo): string
    {
        return match ($tipo) {
            'foto'  => 'bi-image',
            'video' => 'bi-camera-video',
            default => 'bi-file-earmark',
        };
    }
}

if (!function_exists('silo_carpeta_partes')) {
    /**
     * Descompone la pieza en las partes del nombre troceado, ya resueltas y
     * agrupadas, para las vistas alternativas de la prueba A/B
     * (_listado_piezas_v2 / _galeria_piezas_v2). NO pinta HTML: devuelve los
     * datos y cada parcial decide la forma. Mismas reglas que
     * silo_badges_carpeta() — año de la fecha o de los 2 primeros dígitos
     * del ID, categoría 'sin_clasificar' se trata como vacía, y la etiqueta
     * de contenido «(Fotos + Vídeos)» de la temática se saca aparte en
     * `contenido` (subconjunto ordenado de fotos/videos/montajes).
     *
     * @return array{
     *   anio: string,
     *   categoria: string,
     *   eventos: string[],
     *   temas: string[],
     *   lugares: string[],
     *   personas: string[],
     *   otros: array<string, string[]>,
     *   contenido: string[]
     * }
     */
    function silo_carpeta_partes(array $pieza): array
    {
        $anio = '';
        if (preg_match('/^(\d{4})-/', (string) ($pieza['fecha'] ?? ''), $mm)) {
            $anio = $mm[1];
        } elseif (preg_match('/^(\d{2})\d{4}$/', (string) ($pieza['id_negocio'] ?? ''), $mm)) {
            $anio = '20' . $mm[1];
        }

        $categoria = silo_titulo_categoria((string) ($pieza['categoria_nombre'] ?? ''));
        if ($categoria !== '' && strtolower($categoria) === 'sin_clasificar') {
            $categoria = '';
        }

        $eventos = $temas = $lugares = $personas = [];
        $otros     = [];
        $contenido = [];

        foreach ($pieza['atributos'] ?? [] as $a) {
            $tipo   = (string) $a['tipo'];
            $nombre = (string) $a['nombre'];

            if ($tipo === 'tema') {
                $det = silo_contenido_detectar($nombre);
                if ($det !== null) {
                    if ($det['base'] !== '') {
                        $temas[] = $det['base'];
                    }
                    foreach ($det['claves'] as $c) {
                        $contenido[$c] = true;
                    }
                } else {
                    $temas[] = $nombre;
                }
                continue;
            }

            match ($tipo) {
                'evento'  => $eventos[]  = $nombre,
                'lugar'   => $lugares[]  = $nombre,
                'persona' => $personas[] = $nombre,
                default   => $otros[$tipo][] = $nombre,
            };
        }

        return [
            'anio'      => $anio,
            'categoria' => $categoria,
            'eventos'   => $eventos,
            'temas'     => $temas,
            'lugares'   => $lugares,
            'personas'  => $personas,
            'otros'     => $otros,
            'contenido' => array_values(array_filter(
                ['fotos', 'videos', 'montajes'],
                static fn ($c) => isset($contenido[$c]),
            )),
        ];
    }
}

if (!function_exists('silo_titulo_carpeta')) {
    /** Título legible a partir de silo_carpeta_partes(): la temática y, si no hay, evento, lugar o categoría. */
    function silo_titulo_carpeta(array $partes): string
    {
        return implode(' · ', $partes['temas'] ?: $partes['eventos'] ?: $partes['lugares']) ?: ($partes['categoria'] ?: 'Sin título');
    }
}

if (!function_exists('silo_fecha_carpeta')) {
    /**
     * Fecha con la precisión que lleva el nombre de la carpeta: «2023»,
     * «agosto de 2023» o «26 de agosto de 2023». El 1 de enero es el
     * comodín de «solo sé el año», así que se queda en el año.
     */
    function silo_fecha_carpeta(array $pieza): string
    {
        if (!preg_match('/^\S+\s+(\d{4})(\d\d)?(\d\d)?\b/', (string) $pieza['nombre_carpeta'], $m)) {
            return empty($pieza['fecha']) ? 'Sin fecha' : silo_fecha_humana($pieza['fecha']);
        }
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $mes   = $meses[(int) ($m[2] ?? 0)] ?? '';
        if ($mes === '' || (($m[2] ?? '') . ($m[3] ?? '')) === '0101') {
            return $m[1];
        }

        return (empty($m[3]) || $m[3] === '00' ? '' : (int) $m[3] . ' de ') . $mes . ' de ' . $m[1];
    }
}

if (!function_exists('silo_migas')) {
    /**
     * Migas de las pantallas de Silo, siempre desde «Silo»: ruta => texto en
     * los pasos intermedios y solo el texto en el último, que es donde estás.
     */
    function silo_migas(array $pasos): string
    {
        $ultimo = array_pop($pasos);
        $html   = $ultimo === null
            ? '<span class="t1" aria-current="page">Silo</span>'
            : '<a class="miga" href="' . site_url('silo') . '">Silo</a>';
        foreach ($pasos as $ruta => $texto) {
            $html .= '<i class="bi bi-chevron-right"></i><a class="miga" href="' . site_url($ruta) . '">' . esc((string) $texto) . '</a>';
        }
        if ($ultimo !== null) {
            $html .= '<i class="bi bi-chevron-right"></i><span class="t1" aria-current="page">' . esc((string) $ultimo) . '</span>';
        }

        return '<nav class="fv-crumbs" aria-label="Dónde estás">' . $html . '</nav>';
    }
}

if (!function_exists('silo_unidad_nombre')) {
    /** Una unidad por su pegatina (A64-1); sin ella, nivel y número. Espera etiqueta, nivel y numero. */
    function silo_unidad_nombre(array $unidad): string
    {
        $etiqueta = trim((string) ($unidad['etiqueta'] ?? ''));

        return $etiqueta !== '' ? silo_nombre_sin_contenido($etiqueta) : 'Nivel ' . (int) $unidad['nivel'] . ' #' . (int) $unidad['numero'];
    }
}

if (!function_exists('silo_unidad_estado')) {
    /**
     * Cómo está una unidad, en pocas palabras. `$copia` es
     * SiloCopiaService::pendiente() si recibe copias (USB o espejo) y null si
     * es un Maestro; `$tarea`, su último escaneo pedido desde la web.
     *
     * @return array{0: string, 1: string, 2: string} [texto, clase de color, qué hacer]
     */
    function silo_unidad_estado(array $unidad, ?array $copia, ?array $tarea, int $carpetas): array
    {
        $nombre = silo_unidad_nombre($unidad);
        $ultima = $unidad['ultima_sincronizacion'] ? silo_fecha_humana($unidad['ultima_sincronizacion']) : '';

        if ($copia === null) {
            return match (true) {
                in_array($tarea['estado'] ?? '', ['pendiente', 'en_curso'], true) => ['Esperando al agente', 'e-warn', 'Escaneo pedido: se hará cuando ejecutes silo en el PC.'],
                ($tarea['estado'] ?? '') === 'error' => ['Error en el escaneo', 'e-bad', (string) ($tarea['error'] ?? '')],
                $ultima !== ''                       => ['Escaneado: ' . $ultima, 'e-ok', ''],
                default                              => ['Sin escanear', 'e-warn', 'Ejecuta silo en el PC.'],
            };
        }
        if (($unidad['vinculada_en'] ?? null) === null) {
            return ['Sin disco', 'e-warn', 'No entra en el reparto ni en las copias. Conecta su USB y ejecuta silo --alta.'];
        }
        if ($copia['al_dia']) {
            return $carpetas === 0 && $unidad['espejo_de'] === null
                ? ['Vacío', 'e-neu', 'El reparto no le ha dado nada todavía.']
                : ['Al día', 'e-ok', $ultima !== '' ? 'Última copia: ' . $ultima : ''];
        }
        if ($unidad['espejo_de'] !== null) {
            return ['Por detrás del Maestro', 'e-warn', 'Ejecuta silo --copiar ' . $nombre];
        }

        return [implode(' · ', array_filter([
            $copia['piezas'] ? $copia['piezas'] . ' por copiar (' . silo_tamano_corto((int) $copia['bytes']) . ')' : '',
            $copia['renombrar'] ? $copia['renombrar'] . ' por renombrar' : '',
        ])), 'e-warn', 'Ejecuta silo --copiar ' . $nombre];
    }
}

if (!function_exists('silo_etiquetas')) {
    /**
     * Lo que lleva una carpeta, en etiquetas de color: verde fotos, naranja
     * vídeos, azul montajes (colores en silo-suave.css, .tc-*).
     *
     * @param string[] $claves de ['fotos', 'videos', 'montajes']
     */
    function silo_etiquetas(array $claves): string
    {
        $html = '';
        foreach (['fotos' => ['Fotos', 'image'], 'videos' => ['Vídeos', 'camera-video'], 'montajes' => ['Montajes', 'film']] as $clave => [$texto, $icono]) {
            if (in_array($clave, $claves, true)) {
                $html .= '<span class="sv-tipo tc-' . $clave . '"><i class="bi bi-' . $icono . '" aria-hidden="true"></i>' . $texto . '</span>';
            }
        }

        return $html;
    }
}
