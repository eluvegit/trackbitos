<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('silo/_estilos_control') ?>
<?php $sin = count(array_filter($huecos, static fn ($h) => ($h['motivo'] ?? '') === '')); ?>
<style>
    .si { max-width: 52rem; }
    .si-fila { border: 1px solid var(--bs-border-color); border-radius: .75rem; padding: .85rem 1rem; margin-bottom: .6rem; }
    .si-fila.falta { border-color: var(--silo-accent, #fbbf24); }
    .si-id { font-family: var(--bs-font-monospace); font-weight: 700; font-size: 1.05rem; }
    .si-nombre { overflow-wrap: anywhere; }
</style>
<div class="silo-control-breadcrumb">
    <span class="silo-control-dot"></span>
    <a href="<?= site_url('silo') ?>">Silo</a> / <a href="<?= site_url('silo/avisos') ?>">Avisos</a> / ID sin carpeta
</div>
<h1 class="silo-control-titulo">ID <strong>sin carpeta</strong></h1>

<div class="si">
    <?php if (session('success')): ?><div class="alert alert-success py-2"><?= esc(session('success')) ?></div><?php endif; ?>
    <?php if (session('error')): ?><div class="alert alert-danger py-2"><?= esc(session('error')) ?></div><?php endif; ?>

    <?php if ($reservadas): ?>
        <h2 class="h6 mt-3">Preparadas, sin meter todavía</h2>
        <?php foreach ($reservadas as $r): ?>
            <a class="si-fila d-block text-decoration-none text-body" href="<?= site_url('silo/nueva/' . $r['id_negocio']) ?>">
                <span class="si-nombre"><?= esc($r['nombre']) ?></span>
            </a>
        <?php endforeach; ?>
    <?php endif; ?>

    <h2 class="h6 mt-4">Huecos en la numeración</h2>
    <?php if (! $huecos): ?>
        <p class="text-muted">Ninguno: todos los números tienen su carpeta.</p>
    <?php else: ?>
        <p class="text-muted"><?= $sin ? ($sin === 1 ? 'Hay 1 sin explicar.' : "Hay {$sin} sin explicar.") . ' Si alguno se borró por descuido, recupéralo de un USB; si no, apunta qué pasó.' : 'Todos explicados.' ?> Estos números no se vuelven a usar.</p>
    <?php endif; ?>

    <?php foreach ($huecos as $h): ?>
        <?php $falta = ($h['motivo'] ?? '') === ''; ?>
        <div class="si-fila <?= $falta ? 'falta' : '' ?>" id="id-<?= esc($h['id'], 'attr') ?>">
            <div class="d-flex flex-wrap gap-2 align-items-baseline">
                <span class="si-id"><?= esc($h['id']) ?><?= $h['hasta'] ? '–' . esc($h['hasta']) : '' ?></span>
                <?php if ($h['baja_en']): ?><span class="small text-muted">desapareció el <?= esc(date('d/m/Y', strtotime($h['baja_en']))) ?></span><?php endif; ?>
            </div>
            <?php if ($h['hasta']): ?>
                <div class="small">Son muchos números seguidos: seguramente hay una carpeta con el ID mal puesto justo después. Corrígelo en <code>J:\</code> y ejecuta <code>silo</code>.</div>
            <?php else: ?>
                <div class="si-nombre small"><?= $h['nombre'] ? esc($h['nombre']) : 'No consta qué era.' ?></div>
                <?php if ($h['copias']): ?><div class="small">Estaba copiada en <b><?= esc($h['copias']) ?></b></div><?php endif; ?>
                <form class="d-flex gap-2 mt-2" method="post" action="<?= site_url('silo/ids/' . $h['id']) ?>">
                    <?= csrf_field() ?>
                    <input class="form-control form-control-sm" name="motivo" maxlength="500" value="<?= esc((string) $h['motivo'], 'attr') ?>" placeholder="Por qué no está: repetida, número saltado…" aria-label="Motivo del <?= esc($h['id'], 'attr') ?>">
                    <button class="btn btn-sm <?= $falta ? 'btn-warning' : 'btn-outline-secondary' ?>">Guardar</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
