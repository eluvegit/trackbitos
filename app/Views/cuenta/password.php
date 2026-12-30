<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>

<h5 class="mb-3">
    <i class="bi bi-person-lock text-primary"></i>
    Mi cuenta
</h5>

<?php if (session('message')): ?>
    <div class="alert alert-success"><?= esc(session('message')) ?></div>
<?php endif; ?>

<?php if (session('error')): ?>
    <div class="alert alert-danger"><?= esc(session('error')) ?></div>
<?php endif; ?>

<?php if (session('errors')): ?>
    <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach (session('errors') as $e): ?><li><?= esc($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="card" style="max-width: 480px;">
    <div class="card-header">Cambiar contraseña</div>
    <div class="card-body">
        <p class="text-muted">Usuario: <strong><?= esc($user->username ?? $user->email) ?></strong></p>

        <form method="post" action="<?= site_url('cuenta/password') ?>">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="current_password" class="form-label">Contraseña actual</label>
                <input type="password" class="form-control" name="current_password" id="current_password" required>
            </div>

            <div class="mb-3">
                <label for="password" class="form-label">Nueva contraseña</label>
                <input type="password" class="form-control" name="password" id="password" required>
            </div>

            <div class="mb-3">
                <label for="pass_confirm" class="form-label">Confirmar nueva contraseña</label>
                <input type="password" class="form-control" name="pass_confirm" id="pass_confirm" required>
            </div>

            <button type="submit" class="btn btn-primary">Actualizar contraseña</button>
        </form>
    </div>
</div>

<?php if (in_groups('admin')): ?>
    <?php $sinRevisar = (new \App\Services\CopiaLimpia())->sinRevisar(); ?>
    <div class="card mt-4" style="max-width: 480px;">
        <div class="card-header">Copia limpia para Claude</div>
        <div class="card-body">
            <p>Descarga tus datos en un <code>.sql</code> para subirlo al chat, sin usuarios, contraseñas, tokens ni las modelos de tus sesiones.</p>
            <p class="text-muted small">Incluye peso, lesiones y recordatorios médicos. No se guarda ninguna copia en el servidor.</p>
            <?php if ($sinRevisar): ?><p class="text-warning small">Tablas nuevas que se quedan fuera hasta revisarlas: <?= esc(implode(', ', $sinRevisar)) ?>.</p><?php endif; ?>
            <form method="post" action="<?= site_url('cuenta/copia-limpia') ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary"><i class="bi bi-download"></i> Descargar copia limpia</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?= $this->endSection() ?>
