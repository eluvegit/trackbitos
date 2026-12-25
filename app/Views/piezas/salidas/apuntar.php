<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<?php
/**
 * Albarán en borrador, para apuntar con botones sin recargar. Mismas filas y
 * barra que «Pendientes y de pedido» (piezas-cajas.css). En PC, la foto y «Se
 * lleva» quedan fijas a un lado; en móvil, abajo. La pinta piezas-albaran.js.
 */
$ver     = static fn (string $f): int => (int) @filemtime(FCPATH . $f);
$id      = (int) $salida['id'];
$destino = $destinos[$salida['destino_id']] ?? 'Sin destino';
?>
<link rel="stylesheet" href="<?= base_url('assets/css/piezas-cajas.css') ?>?v=<?= $ver('assets/css/piezas-cajas.css') ?>">
<link rel="stylesheet" href="<?= base_url('assets/css/piezas-albaran.css') ?>?v=<?= $ver('assets/css/piezas-albaran.css') ?>">

<div class="fv pv cr ab" id="albaran">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><a href="<?= site_url('piezas/salidas') ?>">Albaranes</a><i class="bi bi-chevron-right"></i><span>#<?= $id ?></span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/salidas') ?>" class="fv-gbtn ab-volver"><i class="bi bi-chevron-left"></i> Albaranes</a>
            <button type="button" class="fv-gbtn" data-bs-toggle="modal" data-bs-target="#modalDatosAlbaran"><i class="bi bi-pencil"></i> <?= $foto ? 'Editar datos' : 'Datos y foto' ?></button>
            <form method="post" action="<?= site_url('piezas/salidas/' . $id . '/borrar') ?>" onsubmit="return confirm('¿Borrar este albarán y su foto?');">
                <?= csrf_field() ?>
                <button type="submit" class="fv-gbtn peligro"><i class="bi bi-trash"></i> Borrar</button>
            </form>
            <a href="<?= site_url('piezas/salidas/' . $id . '?botones=0') ?>" class="fv-gbtn" title="Volver a la pantalla de antes"><i class="bi bi-arrow-left-right"></i> Vista anterior</a>
        </div>
    </div>

    <div class="ab-hero">
        <h1><?= esc($destino) ?></h1>
        <div class="fv-meta">
            <span class="fv-estado e-warn">Borrador · todavía no toca el stock</span>
            <span><?= esc(date('d/m/Y', strtotime($salida['fecha']))) ?></span>
            <?php if (!empty($salida['nota'])): ?><span><?= esc($salida['nota']) ?></span><?php endif; ?>
        </div>
    </div>

    <?php if (session('success')): ?><div class="fv-flash fv-flash-ok"><i class="bi bi-check-circle"></i> <?= esc(session('success')) ?></div><?php endif; ?>
    <?php if (session('error')): ?><div class="fv-flash fv-flash-err"><i class="bi bi-exclamation-triangle"></i> <?= esc(session('error')) ?></div><?php endif; ?>

    <?php if ($foto): ?>
        <div class="ab-fotofija" data-ab-fotofija hidden>
            <a href="<?= esc($foto['vista'], 'attr') ?>" data-foto-grande title="Ver en grande"><img src="<?= esc($foto['vista'], 'attr') ?>" alt="Foto del albarán" loading="lazy"></a>
            <button type="button" data-h="foto" aria-label="Cerrar la foto"><i class="bi bi-x-lg"></i></button>
        </div>
    <?php endif; ?>

    <div class="ab-grid">
        <div class="cr ab-main" data-ab-main data-vista="lista">
            <div class="ab-mandos">
                <div class="cr-tabs" role="group" aria-label="De dónde sale">
                    <button type="button" data-tab="impresas">Pendientes <b></b></button>
                    <button type="button" data-tab="pedido">Pedido <b></b></button>
                    <button type="button" data-tab="ultimas">Últimas <b></b></button>
                    <button type="button" data-tab="hueco">Estuches <b></b></button>
                    <button type="button" data-tab="lleva" class="ab-tab-lleva">Se lleva <b></b></button>
                </div>
                <label class="cr-buscar"><i class="bi bi-search"></i><input type="search" data-ab-buscar placeholder="Buscar en todo" title="Nombre, SKU o hueco (E1H2)" autocomplete="off" aria-label="Buscar en todo por nombre, SKU o hueco"></label>
                <button type="button" class="cr-chip" data-h="vista" title="Cambiar entre lista y fotos"></button>
            </div>

            <section class="cr-caja ab-caja">
                <header><h2 data-ab-titulo></h2><span data-ab-uds></span><button type="button" data-h="caja"><i class="bi bi-plus-lg"></i> Toda la caja</button></header>
                <div class="cr-lista" data-ab-lista></div>
                <p class="cr-nada" data-ab-nada hidden></p>
            </section>

            <div class="ab-dock">
                <div class="ab-pieza" data-ab-barra role="region" aria-label="Pieza elegida" hidden></div>
                <div class="ab-resumen">
                    <?php if ($foto): ?><button type="button" class="ab-bfoto" data-h="foto" aria-pressed="false"><i class="bi bi-image"></i> Foto</button><?php endif; ?>
                    <span data-ab-cuenta></span>
                    <button type="button" class="fv-btn fv-btn-pri" data-h="confirmar"><i class="bi bi-check2-circle"></i> Confirmar</button>
                </div>
            </div>
        </div>

        <aside class="ab-lado">
            <?php if ($foto): ?>
                <a href="<?= esc($foto['vista'], 'attr') ?>" class="ab-foto" data-foto-grande title="Ver en grande"><img src="<?= esc($foto['vista'], 'attr') ?>" alt="Foto del albarán"></a>
            <?php else: ?>
                <button type="button" class="ab-foto vacia" data-bs-toggle="modal" data-bs-target="#modalDatosAlbaran"><i class="bi bi-camera"></i> Añadir la foto del albarán</button>
            <?php endif; ?>
            <header><h2>Se lleva</h2><span data-ab-cuenta></span></header>
            <div class="ab-lleva" data-ab-lleva></div>
            <p class="cr-nada" data-ab-lleva-nada>Todavía nada. Pulsa + en lo que se lleva.</p>
            <button type="button" class="fv-btn fv-btn-pri" data-h="confirmar"><i class="bi bi-check2-circle"></i> Confirmar salida</button>
        </aside>
    </div>

    <div class="cr-toast" data-ab-toast role="status" aria-live="polite" hidden>
        <span></span><button type="button" data-h="undo"><i class="bi bi-arrow-counterclockwise"></i> Deshacer</button>
    </div>
</div>

<div class="modal fade" id="modalConfirmarAlbaran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="post" action="<?= site_url('piezas/salidas/' . $id . '/confirmar') ?>" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title">Confirmar salida · <?= esc($destino) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" data-ab-confirma></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Seguir apuntando</button>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check2-circle"></i> Confirmar</button>
            </div>
        </form>
    </div>
</div>

<?= $this->include('piezas/salidas/_modal_datos') ?>
<?= view('piezas/_foto_grande') ?>

<script>
window.AB = <?= json_encode([
    'id'     => $id,
    'url'    => site_url('piezas/salidas/' . $id . '/cantidades'),
    'pieza'  => site_url('piezas/existencias'),
    'csrf'   => [csrf_token(), csrf_hash()],
    'piezas' => $catalogo,
    'estado' => $estado,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS) ?>;
</script>
<script src="<?= base_url('assets/js/piezas-albaran.js') ?>?v=<?= $ver('assets/js/piezas-albaran.js') ?>" defer></script>

<?= $this->endSection() ?>
