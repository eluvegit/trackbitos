<?php

use App\Models\NotaModel;

if (! function_exists('notas_patron')) {
    /** Patrón que encuentra las palabras sin mirar acentos, como hace la base de datos. Null si no hay ninguna. */
    function notas_patron(array $terminos): ?string
    {
        if ($terminos === []) {
            return null;
        }
        $clases = ['a' => '[aáàâä]', 'e' => '[eéèêë]', 'i' => '[iíìîï]', 'o' => '[oóòôö]', 'u' => '[uúùûü]', 'n' => '[nñ]', 'c' => '[cç]'];
        $base   = [];
        foreach ($clases as $letra => $clase) {
            foreach (mb_str_split(trim($clase, '[]')) as $c) {
                $base[$c] = $letra;
            }
        }
        usort($terminos, static fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $partes = array_map(static fn (string $t) => implode('', array_map(
            static fn (string $c) => isset($base[$c]) ? $clases[$base[$c]] : preg_quote($c, '~'),
            mb_str_split(mb_strtolower($t))
        )), $terminos);

        return '~(' . implode('|', $partes) . ')~iu';
    }
}

if (! function_exists('nota_titulo')) {
    /** Comienzo de la nota que hace de título: la primera línea o, si es larga, la primera frase. '' si no hay nada corto. */
    function nota_titulo(string $texto): string
    {
        $linea = explode("\n", $texto, 2)[0];
        if (mb_strlen($linea) <= 100) {
            return $linea;
        }

        return preg_match('/^.{8,100}?[.:;!?](?=\s)/u', $linea, $m) === 1 ? $m[0] : '';
    }
}

if (! function_exists('nota_html')) {
    /** Texto escapado, con el título en negrita, las etiquetas como enlaces y lo buscado resaltado. */
    function nota_html(string $texto, array $terminos = []): string
    {
        $patron  = notas_patron($terminos);
        $marcar  = static function (string $t) use ($patron): string {
            if ($patron === null) {
                return esc($t);
            }
            $html = '';
            foreach (preg_split($patron, $t, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $trozo) {
                $html .= $i % 2 ? '<mark>' . esc($trozo) . '</mark>' : esc($trozo);
            }

            return $html;
        };
        $pintar = static function (string $t) use ($marcar): string {
            $html = '';
            foreach (preg_split('~(' . trim(NotaModel::ETIQUETA, '~u') . ')~u', $t, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $trozo) {
                $html .= $i % 2
                    ? '<a class="nt-et" href="' . site_url('notas') . '?q=' . rawurlencode(mb_strtolower($trozo)) . '">' . $marcar($trozo) . '</a>'
                    : $marcar($trozo);
            }

            return $html;
        };
        $texto  = trim($texto);
        $titulo = nota_titulo($texto);

        return ($titulo !== '' ? '<b>' . $pintar($titulo) . '</b>' : '') . $pintar(substr($texto, strlen($titulo)));
    }
}

if (! function_exists('nota_grupo')) {
    /** Bajo qué rótulo va: Fijadas, Hoy, Esta semana o el mes. */
    function nota_grupo(array $nota): string
    {
        if (! empty($nota['fijada_at']) && $nota['archivada_at'] === null) {
            return 'Fijadas';
        }
        $t = strtotime((string) $nota['created_at']);
        if ($t >= strtotime('today')) {
            return 'Hoy';
        }
        if ($t >= strtotime('monday this week')) {
            return 'Esta semana';
        }
        $meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

        return $meses[(int) date('n', $t) - 1] . (date('Y', $t) === date('Y') ? '' : ' ' . date('Y', $t));
    }
}
