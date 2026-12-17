<?php
// app/Helpers/enlaces_red_helper.php — piezas pequeñas de Enlaces › Descubre

if (!function_exists('red_url')) {
    /** URL que abre un enlace: la suya, o su página de notas si no es una web. */
    function red_url(array $e): string
    {
        return preg_match('~^https?://~i', (string) $e['url']) ? $e['url'] : site_url('enlaces/pagina/' . $e['id']);
    }
}

if (!function_exists('red_texto')) {
    /** Texto escapado, con los «#123» convertidos en el enlace que nombran. */
    function red_texto(?string $s, array $items = []): string
    {
        return preg_replace_callback('/(?<!&)#(\d{1,6})\b/', static function ($m) use ($items) {
            $e = $items[(int) $m[1]] ?? null;

            return $e ? '<a href="' . esc(red_url($e), 'attr') . '" target="_blank" rel="noopener" title="' . esc($e['titulo'], 'attr') . '">' . esc(mb_strimwidth($e['titulo'], 0, 40, '…')) . '</a>' : '';
        }, esc((string) $s));
    }
}

if (!function_exists('red_item')) {
    /** Tarjeta de un enlace. $op: texto, papel o rotulo, grupo (id del que sale, 0 = sin grupo: pinta «mover»). */
    function red_item(?array $e, array $op = []): string
    {
        return $e ? view('enlaces/red/_item', ['e' => $e, 'o' => $op], ['saveData' => false]) : '';
    }
}
