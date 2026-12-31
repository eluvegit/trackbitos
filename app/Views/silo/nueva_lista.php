<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('silo/_estilos_control') ?>
<?php $id = $reserva['id_negocio']; $cmd = 'silo --nueva ' . $id; $dentro = $reserva['pieza_id'] !== null; ?>
<style>
    .sl { max-width: 44rem; }
    .sl-nombre, .sl-cmd { font-family: var(--bs-font-monospace); background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .7rem .85rem; overflow-wrap: anywhere; }
    .sl-cmd { display: flex; align-items: center; gap: .5rem; font-size: 1.05rem; }
    .sl li { margin-bottom: 1.1rem; }
</style>
<div class="silo-control-breadcrumb">
    <span class="silo-control-dot"></span>
    <a href="<?= site_url('silo') ?>">Silo</a> / Preparar una sesión / <?= esc($id) ?>
</div>
<h1 class="silo-control-titulo"><strong><?= esc($id) ?></strong> <?= $dentro ? 'ya está en el catálogo' : 'reservado' ?></h1>

<div class="sl">
    <?php if ($dentro): ?>
        <p>Si no has contestado que sí a las dos preguntas del comando, falta <code>silo --web subir</code> para verla en la web y <code>silo --copiar</code> para llevarla a los USB.</p>
        <a class="btn btn-warning" href="<?= site_url('silo/' . $reserva['pieza_id']) ?>">Ver la sesión</a>
        <a class="btn btn-outline-secondary" href="<?= site_url('silo/nueva') ?>">Preparar otra</a>
    <?php else: ?>
        <div class="sl-nombre mb-4"><?= esc($reserva['nombre']) ?></div>
        <ol>
            <li>Conecta el Maestro (<b>J:</b>) y el disco donde está la sesión.</li>
            <li>Abre PowerShell en el ordenador y pega:
                <div class="sl-cmd mt-2"><code><?= esc($cmd) ?></code>
                    <button type="button" class="btn btn-sm btn-warning ms-auto" id="sl-copiar" data-copiar="<?= esc($cmd, 'attr') ?>">Copiar</button></div>
            </li>
            <li>Contesta a lo que pregunte. Él copia la carpeta al Maestro, comprueba que ha llegado bien, le pone este nombre y la mete en el catálogo. El original no se toca.</li>
        </ol>
        <?php if (($reserva['datos']['origen'] ?? '') !== ''): ?>
            <p class="small text-muted">La cogerá de <code><?= esc($reserva['datos']['origen']) ?></code></p>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <a class="btn btn-outline-secondary" href="<?= site_url('silo/nueva/' . $id . '/corregir') ?>">Corregir</a>
            <form method="post" action="<?= site_url('silo/nueva/' . $id . '/anular') ?>" onsubmit="return confirm('¿Anular la reserva del <?= esc($id, 'js') ?>?')">
                <?= csrf_field() ?><button class="btn btn-outline-danger">Anular</button>
            </form>
        </div>
    <?php endif; ?>
</div>
<script>
document.getElementById('sl-copiar')?.addEventListener('click', async e => {
    try { await navigator.clipboard.writeText(e.target.dataset.copiar); e.target.textContent = 'Copiado'; } catch (x) {}
});
</script>
<?= $this->endSection() ?>
