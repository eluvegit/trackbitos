<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<?php
/**
 * Pendientes y pedido, para repartir con botones sin recargar. Prima de
 * «Últimas impresas» pero compacta: aquí puede haber decenas de piezas. En
 * PC los controles van en la fila; en móvil, tableta y fotos, en una única
 * barra abajo para la pieza tocada. La pinta piezas-cajas.js.
 */
$ver = static fn (string $f): int => (int) @filemtime(FCPATH . $f);
?>
<link rel="stylesheet" href="<?= base_url('assets/css/piezas-cajas.css') ?>?v=<?= $ver('assets/css/piezas-cajas.css') ?>">

<div class="fv pv cr" id="cajasReparto" data-vista="lista" data-caja="impresas">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><span>Pendientes y de pedido</span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/ubicaciones/ultimas') ?>" class="fv-gbtn"><i class="bi bi-box-arrow-in-down"></i> Últimas impresas</a>
            <a href="<?= site_url('piezas/salidas') ?>" class="fv-gbtn"><i class="bi bi-receipt"></i> Albaranes</a>
            <a href="<?= site_url('piezas/ayuda/stock') ?>" class="fv-gbtn"><i class="bi bi-signpost-2"></i> Guía</a>
            <a href="<?= site_url('piezas/ubicaciones/cajas?reparto=0') ?>" class="fv-gbtn" title="Volver a la lista de antes"><i class="bi bi-arrow-left-right"></i> Vista anterior</a>
        </div>
    </div>

    <div class="fv-hero"><h1>Pendientes y de pedido</h1></div>

    <?php if (session('success')): ?><div class="fv-flash fv-flash-ok"><i class="bi bi-check-circle"></i> <?= esc(session('success')) ?></div><?php endif; ?>
    <?php if (session('error')): ?><div class="fv-flash fv-flash-err"><i class="bi bi-exclamation-triangle"></i> <?= esc(session('error')) ?></div><?php endif; ?>

    <div class="fv-aviso" data-cr-negativas hidden>
        <i class="bi bi-exclamation-triangle"></i>
        <span><b data-cr-neg-n></b>: en negativo en un sitio mientras quedan en otro. Al cuadrar se pasan de donde sobran a donde faltan; el total no cambia.</span>
        <form method="post" action="<?= site_url('piezas/ubicaciones/cajas/cuadrar') ?>">
            <?= csrf_field() ?>
            <button type="submit" class="fv-btn fv-btn-sm"><i class="bi bi-check2-square"></i> Cuadrar</button>
        </form>
    </div>

    <div class="cr-mandos">
        <div class="cr-tabs" role="group" aria-label="Qué caja">
            <button type="button" data-cr-caja="impresas"><i class="bi bi-box-seam"></i> Pendientes <b></b></button>
            <button type="button" data-cr-caja="pedido"><i class="bi bi-bag"></i> Pedido <b></b></button>
        </div>
        <label class="cr-buscar"><i class="bi bi-search"></i><input type="search" data-cr-buscar placeholder="Buscar" title="Nombre, SKU o hueco" autocomplete="off" aria-label="Buscar por nombre, SKU o hueco"></label>
        <button type="button" class="cr-chip" data-cr-sin aria-pressed="false">Sin hueco <b></b></button>
        <button type="button" class="cr-chip cr-ver" data-cr-vista title="Cambiar entre lista y fotos"></button>
    </div>

    <div class="cr-cajas">
        <?php foreach (['impresas' => ['Caja de pendientes', 'bi-box-seam'], 'pedido' => ['Caja de pedido', 'bi-bag']] as $caja => [$titulo, $icono]): ?>
            <section class="cr-caja" data-caja="<?= $caja ?>">
                <header>
                    <h2><i class="bi <?= $icono ?>"></i> <?= $titulo ?></h2><span data-cr-uds></span>
                    <button type="button" data-h="todo" title="Todo lo de esta caja que ya tiene hueco"><i class="bi bi-geo-alt"></i> Todo a sus huecos</button>
                </header>
                <div class="cr-lista"></div>
                <p class="cr-nada" hidden></p>
            </section>
        <?php endforeach; ?>
    </div>

    <div data-cr-historial></div>

    <div class="cr-barra" data-cr-barra role="region" aria-label="Pieza elegida" hidden></div>

    <div class="cr-oculto" aria-hidden="true">
        <select data-hueco id="crHueco" tabindex="-1">
            <option value="">Elige hueco</option>
            <?php foreach ($huecos as $hid => $codigo): ?>
                <option value="<?= (int) $hid ?>"><?= esc($codigo) ?><?= isset($huecosLibres[$hid]) ? ' (libre)' : '' ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="cr-toast" data-cr-toast role="status" aria-live="polite" hidden>
        <span></span><button type="button" data-h="undo"><i class="bi bi-arrow-counterclockwise"></i> Deshacer</button>
    </div>
</div>

<?= view('piezas/_foto_grande') ?>

<script>
window.CR = <?= json_encode([
    'url'    => site_url('piezas/ubicaciones/cajas/repartir'),
    'pieza'  => site_url('piezas/existencias'),
    'csrf'   => [csrf_token(), csrf_hash()],
    'estado' => $estado,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
</script>
<script src="<?= base_url('assets/js/piezas-cajas.js') ?>?v=<?= $ver('assets/js/piezas-cajas.js') ?>" defer></script>

<?= $this->endSection() ?>
