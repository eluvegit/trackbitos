<?php
// app/Helpers/enlaces_helper.php

if (!function_exists('enl_vista')) {
    /**
     * Vista nueva (estilo fv) o clásica, como en el resto de módulos:
     * ?nueva=0 / ?nueva=1 la fija en la sesión; por defecto, la nueva.
     * También decide los parciales que devuelven las llamadas AJAX.
     */
    function enl_vista(string $vista): string
    {
        $nueva = service('request')->getGet('nueva');
        if ($nueva !== null) {
            session()->set('enlaces_nueva', $nueva === '1');
        }
        return session('enlaces_nueva') !== false ? $vista . '_nueva' : $vista;
    }
}

if (!function_exists('enl_es_roto')) {
    /** ¿El motivo del fallo significa que el enlace ya no existe (y no que nos bloquean)? */
    function enl_es_roto(?string $motivo): bool
    {
        foreach (\App\Services\EnlacesInfoService::MOTIVOS_ROTO as $m) {
            if (str_starts_with((string) $motivo, $m)) return true;
        }
        return false;
    }
}

if (!function_exists('enl_dominio')) {
    /** Dominio sin «www.» de una URL, o ''. */
    function enl_dominio(?string $url): string
    {
        $host = parse_url((string) $url, PHP_URL_HOST);
        return $host ? preg_replace('/^www\./', '', $host) : '';
    }
}

if (!function_exists('enl_duracion')) {
    /** 75 → «1:15», 3700 → «1:01:40». */
    function enl_duracion($segundos): string
    {
        $s = (int) $segundos;
        return $s >= 3600 ? sprintf('%d:%02d:%02d', intdiv($s, 3600), intdiv($s, 60) % 60, $s % 60) : sprintf('%d:%02d', intdiv($s, 60), $s % 60);
    }
}

if (!function_exists('enl_mini')) {
    /** Miniatura de un enlace (fila de enlaces_info) que lo abre, o ''. */
    function enl_mini(?array $info, string $url): string
    {
        if (empty($info['imagen'])) return '';
        return '<a class="en-mini" href="' . esc($url, 'attr') . '" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"><img src="'
            . esc(\App\Services\EnlacesInfoService::imagenUrl($info['imagen']), 'attr') . '" alt="" loading="lazy" onerror="this.parentNode.remove()">'
            . (!empty($info['duracion']) ? '<span>' . enl_duracion($info['duracion']) . '</span>' : '') . '</a>';
    }
}

if (!function_exists('enl_hace')) {
    /** «hoy», «hace 3 días», «hace 2 meses», «hace 1 año». */
    function enl_hace(?string $fecha): string
    {
        $t = $fecha ? strtotime($fecha) : false;
        if (!$t) return '';
        $dias = (int) floor((time() - $t) / 86400);
        if ($dias < 1)   return 'hoy';
        if ($dias < 31)  return 'hace ' . $dias . ($dias === 1 ? ' día' : ' días');
        $meses = (int) floor($dias / 30.44);
        if ($meses < 12) return 'hace ' . $meses . ($meses === 1 ? ' mes' : ' meses');
        $anios = (int) floor($meses / 12);
        return 'hace ' . $anios . ($anios === 1 ? ' año' : ' años');
    }
}

if (!function_exists('enl_volver')) {
    /**
     * Adónde volver tras editar o borrar un enlace: solo páginas de Enlaces
     * de esta misma web (nunca otra web ni el propio formulario); si no
     * vale, cadena vacía.
     */
    function enl_volver(?string $url): string
    {
        $url  = trim((string) $url);
        $base = rtrim(site_url('enlaces'), '/');
        if ($url === '' || !str_starts_with($url, $base)) return '';
        $resto = substr($url, strlen($base));
        if ($resto !== '' && !in_array($resto[0], ['/', '?', '#'], true)) return '';
        if (str_contains($url, '/editar/') || str_contains($url, '/crear') || str_contains($url, '/borrar/')) return '';
        return $url;
    }
}

if (!function_exists('enl_marca_ia')) {
    /** Marquita «IA» si el título lo puso la IA y aún no lo has confirmado (enlaces_items.titulo_ia). */
    function enl_marca_ia(?array $e): string
    {
        if (empty($e['titulo_ia']) || trim((string) ($e['titulo'] ?? '')) === '') return '';
        return '<a class="en-ia-marca" href="' . site_url('enlaces/revision/filas') . '" title="Título puesto por la IA, sin confirmar. Toca para revisarlo.">IA</a>';
    }
}
