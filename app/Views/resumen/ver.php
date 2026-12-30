<?php
$ver   = static fn (string $f) => base_url('assets/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/' . $f) ?: 1);
$total = count($pantallas) + 1;
$hoy   = (int) date('j') . ' de ' . \App\Libraries\ResumenServicio::MESES[(int) date('n')];
$negrita = static fn (string $s) => preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', esc($s));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>Resumen de <?= esc($titulo) ?> · Trackbitos</title>
    <link rel="icon" type="image/x-icon" href="<?= base_url('favicon.ico') ?>">
    <meta name="theme-color" content="#1b1a1d">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Familjen+Grotesk:wght@500;700&display=swap">
    <link rel="stylesheet" href="<?= $ver('css/resumen-ver.css') ?>">
</head>
<body>
<div id="p" aria-hidden="true"><?= str_repeat('<i></i>', $total) ?></div>
<a id="x" href="<?= site_url('resumen') ?>" aria-label="Cerrar el resumen">×</a>
<main id="s" tabindex="0" aria-label="Resumen de <?= esc($titulo, 'attr') ?>, pantallas deslizables">
    <section class="r portada">
        <?= view('resumen/_portada') ?>
        <h1><?= esc($portada) ?></h1>
        <p><?= $enCurso ? 'Hasta hoy, ' . $hoy . '. ' : '' ?>Desliza para verlo.</p>
    </section>
    <?php foreach ($pantallas as $p): ?>
        <section class="<?= $p['color'] ?>">
            <h2><?= esc($p['h']) ?></h2>
            <?php foreach ($p['b'] as $b): ?><?= view('resumen/_bloque', ['b' => $b]) ?><?php endforeach; ?>
            <?php if (isset($p['imagen'])): ?>
                <button type="button" class="guardar" data-titulo="<?= esc($p['h'], 'attr') ?>" data-cifras="<?= esc(json_encode($p['imagen'], JSON_UNESCAPED_UNICODE), 'attr') ?>">Guardar como imagen</button>
            <?php endif; ?>
            <?php if (! empty($p['fin'])): ?><p class="fin"><?= $negrita($p['fin']) ?></p><?php endif; ?>
        </section>
    <?php endforeach; ?>
</main>
<nav><button type="button" id="a" hidden>Atrás</button><button type="button" id="b">Siguiente</button></nav>
<script>window.RESUMEN = <?= json_encode(['clave' => $clave, 'cerrado' => ! $enCurso]) ?>;</script>
<script src="<?= $ver('js/resumen-ver.js') ?>"></script>
</body>
</html>
