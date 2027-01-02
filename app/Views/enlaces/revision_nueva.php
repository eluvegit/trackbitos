<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/**
 * Enlaces — «Sin título» (estilo fv). Dos formas de revisar:
 *   · Por filas: confirmar de un vistazo lo que ya puso la IA (revision/filas).
 *   · De uno en uno: el formulario de siempre, ya relleno con lo de la IA.
 * Mientras tanto, lo propuesto ya se usa en listado, Repaso y Descubre.
 *
 * @var int   $pendientes    sin título + provisionales
 * @var int   $provisionales con título de la IA sin confirmar
 * @var array $faltan        lo que aún se está preparando
 */
$provisionales ??= 0;
$sinNada = max(0, $pendientes - $provisionales);
?>
<div class="fv rc estrecho">
    <?= view('enlaces/_cabecera', [
        'activa' => 'revision',
        'titulo' => 'Sin título',
        'sub'    => '<span>La IA les pone título, categoría y etiquetas al llegar y ya se usan en todas partes. Aquí solo confirmas o corriges.</span>',
    ]) ?>

    <?= view('enlaces/_preparar', ['faltan' => $faltan ?? []]) ?>

    <?= view('enlaces/_rehacer', ['r' => $rehacer ?? []]) ?>

    <?php if ($pendientes > 0): ?>
        <div class="en-rev-dos">
            <a class="fv-panel en-rev-modo" href="<?= site_url('enlaces/revision/filas') ?>">
                <i class="bi bi-list-check"></i>
                <b>Por filas</b>
                <span class="v"><?= (int) $provisionales ?></span>
                <span class="t3">con título de la IA por confirmar. Aceptas de un toque los que estén bien; corriges el resto en un modal.</span>
            </a>
            <a class="fv-panel en-rev-modo" href="<?= site_url('enlaces/revision/item') ?>">
                <i class="bi bi-card-text"></i>
                <b>De uno en uno</b>
                <span class="v"><?= (int) $pendientes ?></span>
                <span class="t3">El formulario completo, ya relleno con lo de la IA<?= $sinNada ? ' (' . $sinNada . ' aún sin nada)' : '' ?>. Atajos: S guardar · N saltar · D borrar.</span>
            </a>
        </div>
    <?php else: ?>
        <div class="fv-panel en-rep-vacio"><div class="emoji">🎉</div><div>Todos tus enlaces tienen título confirmado.</div></div>
    <?php endif; ?>
</div>
<style>
.en-rev-dos { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px; }
.en-rev-modo { display: grid; gap: 4px; text-decoration: none; color: var(--fv-text) !important; transition: border-color .12s, background .12s; }
.en-rev-modo:hover { border-color: var(--fv-accent); background: var(--fv-hover); }
.en-rev-modo .bi { font-size: 22px; color: var(--fv-accent); }
.en-rev-modo b { font-size: 15px; }
.en-rev-modo .v { font-size: 28px; font-weight: 600; font-family: var(--fv-mono); line-height: 1.1; }
.en-rev-modo .t3 { font-size: 12.5px; }
</style>
<?php $this->endSection(); ?>
