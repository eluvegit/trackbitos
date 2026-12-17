<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php use App\Libraries\RedEnlaces; [$txt, , $sub] = RedEnlaces::MOMENTOS[$clave]; ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'para_ti', 'titulo' => esc($txt), 'sub' => '<span>' . esc($sub) . '</span>', 'migas' => ['Descubre' => site_url('enlaces/descubre'), $txt => null],
        'acciones' => '<a class="fv-btn fv-btn-pri" href="' . current_url() . '"><i class="bi bi-shuffle"></i>Otros seis</a>'], ['saveData' => false]) ?>
    <div class="en-pills">
        <?php foreach (RedEnlaces::MOMENTOS as $k => [$t, $ico]): ?><a class="en-chip<?= $k === $clave ? ' on' : '' ?>" href="<?= site_url('enlaces/descubre/momento/' . $k) ?>"><i class="bi <?= $ico ?>"></i><?= $t ?></a><?php endforeach; ?>
    </div>
    <?php if ($items): ?>
        <div class="er-rejilla"><?php foreach ($items as $e) echo red_item($e, ['rotulo' => $e['tema']]); ?></div>
    <?php else: ?><p class="er-nada">No queda nada sin marcar de este tipo.</p><?php endif; ?>
</div>
<?php $this->endSection(); ?>
