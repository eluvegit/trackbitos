<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
$empieza = array_filter($items, static fn ($e) => $e['empieza'] && $e['marca'] !== 'no');
$resto   = array_diff_key($items, $empieza);
$op      = ['grupo' => (int) $grupo['id']];
?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'temas', 'titulo' => esc($grupo['nombre']), 'sub' => '<span>' . esc($grupo['para_que']) . '</span>',
        'migas' => ['Descubre' => site_url('enlaces/descubre'), $grupo['tema'] => site_url('enlaces/descubre/temas/' . $grupo['tema_id']), $grupo['nombre'] => null]], ['saveData' => false]) ?>

    <?php if ($empieza): ?>
        <section class="rc-sec"><h2 class="er-h2">Empieza por aquí</h2><div class="er-rejilla"><?php foreach ($empieza as $e) echo red_item($e, $op); ?></div></section>
    <?php endif; ?>
    <?php if ($resto): ?>
        <section class="rc-sec"><h2 class="er-h2"><?= $empieza ? 'Y además' : 'Enlaces' ?></h2><div class="er-rejilla"><?php foreach ($resto as $e) echo red_item($e, $op); ?></div></section>
    <?php endif; ?>
    <?php if (!$items): ?><p class="er-nada">Este grupo se ha quedado vacío.</p><?php endif; ?>

    <?php if ($cruces): ?>
        <section class="rc-sec"><h2 class="er-h2">Crúzalo con otra cosa</h2><?php foreach ($cruces as $c) echo view('enlaces/red/_cruce', ['c' => $c, 'items' => []], ['saveData' => false]); ?></section>
    <?php endif; ?>

    <details class="er-aparte">
        <summary>Cambiar este grupo</summary>
        <form method="post" action="<?= site_url('enlaces/descubre/grupo/' . $grupo['id']) ?>" class="fv-panel rc-form">
            <?= csrf_field() ?>
            <label class="rc-campo"><span>Nombre</span><input class="fv-input" name="nombre" value="<?= esc($grupo['nombre'], 'attr') ?>" maxlength="160" required></label>
            <label class="rc-campo"><span>Para qué sirve</span><input class="fv-input" name="para_que" value="<?= esc($grupo['para_que'], 'attr') ?>"></label>
            <label class="rc-campo"><span>Tema</span><select class="rc-sel" name="tema_id"><?php foreach ($temas as $t): ?><option value="<?= (int) $t['id'] ?>"<?= $t['id'] == $grupo['tema_id'] ? ' selected' : '' ?>><?= esc($t['nombre']) ?></option><?php endforeach; ?></select></label>
            <div class="rc-pie"><button class="fv-btn fv-btn-pri">Guardar</button></div>
        </form>
    </details>
    <?= view('enlaces/red/_mover', ['grupos' => $grupos], ['saveData' => false]) ?>
</div>
<?php $this->endSection(); ?>
