<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'cruces', 'titulo' => 'Cruces', 'sub' => '<span>Ideas que salen de juntar dos cosas guardadas. Primero las tuyas, luego las menos obvias.</span>'], ['saveData' => false]) ?>
    <?php if ($cruces): ?><div class="er-rejilla"><?php foreach ($cruces as $c) echo view('enlaces/red/_cruce', ['c' => $c, 'items' => $items], ['saveData' => false]); ?></div>
    <?php else: ?><p class="er-nada">No queda ningún cruce.</p><?php endif; ?>
</div>
<?php $this->endSection(); ?>
