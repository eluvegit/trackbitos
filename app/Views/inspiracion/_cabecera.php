<?php
/**
 * Cabecera común de Inspiración (estilo fv). Reutiliza cabecera, diálogos y
 * formularios de recordatorios.css (rc-) y añade lo suyo en inspiracion.css (in-).
 *
 * @var string $activa   galeria | tableros | categorias | ''
 * @var array  $migas    [texto => url|null] tras «Inspiración» (opcional)
 * @var string $titulo   h1 (HTML)
 * @var string $sub      HTML bajo el título (opcional)
 * @var string $acciones HTML a la derecha del título (opcional)
 */
$css = static fn (string $f) => base_url('assets/css/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/css/' . $f) ?: 1);
$migas ??= [];
$sub ??= '';
$acciones ??= '';
$activa ??= '';
$flash = array_filter(['ok' => session()->getFlashdata('success'), 'err' => session()->getFlashdata('error')]);
$niveles = array_merge(
    [['<i class="bi bi-grid" style="font-size:12px"></i>', site_url('dashboard')], ['Inspiración', $migas ? site_url('inspiracion') : null]],
    array_map(fn ($t, $u) => [esc($t), $u], array_keys($migas), array_values($migas))
);
$pestanas = [
    'galeria'    => ['Galería', 'inspiracion', 'bi-images'],
    'tableros'   => ['Tableros', 'inspiracion/tableros', 'bi-easel'],
    'categorias' => ['Categorías', 'inspiracion/categorias', 'bi-folder2'],
];
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $css('ficha-variante.css') ?>">
<link rel="stylesheet" href="<?= $css('recordatorios.css') ?>">
<link rel="stylesheet" href="<?= $css('inspiracion.css') ?>">

<div class="rc-cab">
    <div class="rc-top">
        <nav class="fv-crumbs rc-migas">
            <?php foreach ($niveles as $i => [$texto, $url]): ?>
                <?php if ($i > 0): ?><i class="bi bi-chevron-right"></i><?php endif; ?>
                <?php if ($url): ?><a href="<?= $url ?>"><?= $texto ?></a><?php else: ?><span class="t1 ult"><?= $texto ?></span><?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </div>
    <div>
        <div class="rc-h1"><h1><?= $titulo ?></h1><?php if ($acciones): ?><div class="der in-acciones"><?= $acciones ?></div><?php endif; ?></div>
        <?php if ($sub): ?><div class="rc-sub"><?= $sub ?></div><?php endif; ?>
    </div>
    <nav class="in-tabs">
        <?php foreach ($pestanas as $k => [$n, $u, $ico]): ?>
            <a href="<?= site_url($u) ?>"<?= $k === $activa ? ' class="on" aria-current="page"' : '' ?>><i class="bi <?= $ico ?>"></i><?= $n ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($flash): ?>
        <div class="rc-flash">
            <?php foreach ($flash as $tipo => $msg): ?>
                <div class="fv-flash fv-flash-<?= $tipo ?>"><i class="bi <?= $tipo === 'ok' ? 'bi-check-circle' : 'bi-exclamation-triangle' ?>"></i><?= esc($msg) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
