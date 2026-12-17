<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => '', 'titulo' => 'Descubre'], ['saveData' => false]) ?>
    <div class="fv-flash fv-flash-err"><i class="bi bi-exclamation-triangle"></i><span>Falta preparar los datos: <code>php spark migrate</code> y después <code>php spark enlaces:red-importar</code>.</span></div>
</div>
<?php $this->endSection(); ?>
