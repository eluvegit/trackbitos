<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'temas', 'titulo' => 'Sin grupo', 'sub' => '<span>' . count($items) . ' enlaces que no encajaron en ningún grupo. Con la carpeta los pones en uno.</span>', 'migas' => ['Descubre' => site_url('enlaces/descubre'), 'Qué tengo' => site_url('enlaces/descubre/temas'), 'Sin grupo' => null]], ['saveData' => false]) ?>
    <div class="er-rejilla"><?php foreach ($items as $e) echo red_item($e, ['grupo' => 0]); ?></div>
    <?= view('enlaces/red/_mover', ['grupos' => $grupos], ['saveData' => false]) ?>
</div>
<?php $this->endSection(); ?>
