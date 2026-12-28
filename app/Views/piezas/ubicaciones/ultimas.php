<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<?php
/**
 * Últimas impresas: repartir lo recién sacado de las placas. El servidor
 * manda el estado en JSON y piezas-ultimas.js lo pinta y lo repinta en el
 * sitio tras cada acción (nunca recarga ni mueve la página).
 */
$ver = static fn (string $f): int => (int) @filemtime(FCPATH . $f);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/piezas-ultimas.css') ?>?v=<?= $ver('assets/css/piezas-ultimas.css') ?>">

<div class="fv pv ul" id="ultimas" data-vista="lista">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><span>Últimas impresas</span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/informe-impresas') ?>" class="fv-gbtn"><i class="bi bi-send"></i> Informe</a>
            <a href="<?= site_url('piezas/ubicaciones/cajas') ?>" class="fv-gbtn"><i class="bi bi-box-seam"></i> Pendientes y pedido</a>
            <a href="<?= site_url('piezas/placas') ?>" class="fv-gbtn"><i class="bi bi-printer"></i> Placas</a>
            <a href="<?= site_url('piezas/ayuda/stock') ?>" class="fv-gbtn"><i class="bi bi-signpost-2"></i> Guía</a>
        </div>
    </div>

    <div class="ul-cab">
        <div class="fv-hero">
            <h1>Últimas impresas</h1>
            <div class="fv-meta" data-ul-resumen></div>
        </div>
        <div class="ul-vistas" role="group" aria-label="Cómo verlas">
            <button type="button" data-ul-vista="uno"><i class="bi bi-phone"></i> De una en una</button>
            <button type="button" data-ul-vista="fotos"><i class="bi bi-grid"></i> Fotos</button>
            <button type="button" data-ul-vista="lista"><i class="bi bi-list-ul"></i> Lista</button>
        </div>
    </div>

    <div data-ul-recoger></div>
    <div class="ul-filtro" data-ul-filtro role="group" aria-label="Qué placa"></div>
    <div class="ul-placas" data-ul-placas></div>
    <div class="ul-paso" data-ul-paso hidden>
        <button type="button" data-ul-ir="-1" aria-label="Pieza anterior"><i class="bi bi-chevron-left"></i></button>
        <span data-ul-pos></span>
        <button type="button" data-ul-ir="1" aria-label="Pieza siguiente"><i class="bi bi-chevron-right"></i></button>
    </div>
    <div data-ul-historial></div>

    <?php // El selector de huecos común trabaja sobre un <select>: este no se ve, lo abre el botón de cada pieza. ?>
    <div class="ul-hueco-oculto" aria-hidden="true">
        <select data-hueco id="ulHueco" tabindex="-1">
            <option value="">Elige hueco</option>
            <?php foreach ($huecos as $hid => $codigo): ?>
                <option value="<?= (int) $hid ?>"><?= esc($codigo) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="ul-toast" data-ul-toast role="status" aria-live="polite" hidden>
        <span data-ul-toast-txt></span>
        <button type="button" data-ul-toast-undo><i class="bi bi-arrow-counterclockwise"></i> Deshacer</button>
    </div>
</div>

<?= view('piezas/_foto_grande') ?>

<script>
window.UL = <?= json_encode([
    'url'    => site_url('piezas/ubicaciones/ultimas'),
    'pieza'  => site_url('piezas/existencias'),
    'csrf'   => [csrf_token(), csrf_hash()],
    'estado' => $estado,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
</script>
<script src="<?= base_url('assets/js/piezas-ultimas.js') ?>?v=<?= $ver('assets/js/piezas-ultimas.js') ?>" defer></script>

<?= $this->endSection() ?>
