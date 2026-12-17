<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'temas', 'titulo' => 'Qué tengo', 'sub' => '<span>Todo lo guardado, por temas. Entra donde te pique la curiosidad.</span>'], ['saveData' => false]) ?>
    <div class="er-rejilla">
        <?php $max = max(1, ...array_map('intval', array_column($temas, 'total'))); foreach ($temas as $t): ?>
            <a class="er-grupo er-tema" href="<?= site_url('enlaces/descubre/temas/' . $t['id']) ?>">
                <b><?= esc($t['nombre']) ?></b>
                <span><?= esc($t['que_entra']) ?></span>
                <i class="er-barra"><i style="width:<?= round(100 * $t['total'] / $max) ?>%"></i></i>
                <em><?= (int) $t['total'] ?> enlaces en <?= (int) $t['grupos'] ?> grupos</em>
            </a>
        <?php endforeach; ?>
    </div>
    <?php if ($sueltos): ?><p class="er-hueco"><a href="<?= site_url('enlaces/descubre/sueltos') ?>"><?= $sueltos ?> enlaces sin grupo</a>: los que no encajaron o llegaron después.</p><?php endif; ?>
</div>
<?php $this->endSection(); ?>
