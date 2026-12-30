<?php
if (! logged_in() || ! in_groups('admin')) {
    return;
}
$uri = uri_string();
$de  = '';
foreach (['#^journal/edit/(\d+)$#' => 'journal', '#^notas/(\d+)$#' => 'nota'] as $patron => $tipo) {
    if (preg_match($patron, $uri, $m)) {
        $de = $tipo . ':' . $m[1];
    }
}
$de = $uri === 'journal' ? 'apartados' : $de;
?>
<button type="button" class="rl-btn d-print-none" data-rel="<?= $de ?>" data-rel-cab title="Relacionado con lo que estás viendo" aria-label="Relacionado con lo que estás viendo"><i class="bi bi-magic"></i></button>
