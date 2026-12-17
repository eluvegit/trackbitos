<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'temas', 'titulo' => esc($tema['nombre']), 'sub' => '<span>' . esc($tema['que_entra']) . '</span>', 'migas' => ['Descubre' => site_url('enlaces/descubre'), 'Qué tengo' => site_url('enlaces/descubre/temas'), $tema['nombre'] => null]], ['saveData' => false]) ?>
    <div class="er-rejilla"><?php foreach ($grupos as $g) echo view('enlaces/red/_grupo', ['g' => $g, 'conTema' => false], ['saveData' => false]); ?></div>
</div>
<?php $this->endSection(); ?>
