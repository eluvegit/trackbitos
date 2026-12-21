<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
/**
 * Inspiración — categorías. La IA lee la descripción para decidir.
 *
 * @var array $categorias
 * @var array $cuenta categoria_id => n
 */
?>
<div class="fv rc in">
    <?= view('inspiracion/_cabecera', [
        'activa' => 'categorias',
        'migas'  => ['Categorías' => null],
        'titulo' => 'Categorías',
        'sub'    => 'La IA lee la descripción para decidir qué va en cada una',
    ]) ?>
    <form class="rc-form" method="post" action="<?= site_url('inspiracion/categorias/guardar') ?>">
        <button class="visually-hidden" tabindex="-1" aria-hidden="true">Guardar</button><?php // Intro guarda: sin esto pulsaría la primera papelera ?>
        <div class="in-cats">
            <?php foreach ($categorias as $c): $id = (int) $c['id']; $n = (int) ($cuenta[$id] ?? 0); ?>
                <div class="in-cat">
                    <input class="fv-input" name="cat[<?= $id ?>][nombre]" value="<?= esc($c['nombre'], 'attr') ?>" maxlength="80" aria-label="Nombre">
                    <textarea class="fv-input" name="cat[<?= $id ?>][descripcion]" rows="2" aria-label="Descripción" placeholder="Qué va aquí"><?= esc($c['descripcion']) ?></textarea>
                    <a class="t3" href="<?= site_url('inspiracion?cat=' . $id) ?>"><?= $n ?> <i class="bi bi-image"></i></a>
                    <button type="submit" class="fv-ibtn" title="Borrar la categoría (las imágenes se quedan)" formaction="<?= site_url("inspiracion/categorias/$id/borrar") ?>" formnovalidate onclick="return this.dataset.ok || (this.dataset.ok = 1, this.innerHTML = '¿Seguro?', this.style.width = 'auto', this.style.color = 'var(--fv-bad)', false)"><i class="bi bi-trash"></i></button>
                </div>
            <?php endforeach; ?>
            <div class="in-cat nueva">
                <input class="fv-input" name="nueva[nombre]" maxlength="80" placeholder="Categoría nueva" aria-label="Nombre de la categoría nueva">
                <textarea class="fv-input" name="nueva[descripcion]" rows="2" placeholder="Qué va aquí" aria-label="Descripción de la categoría nueva"></textarea>
            </div>
        </div>
        <div class="rc-dialogo-pie"><button class="fv-btn fv-btn-pri">Guardar</button></div>
    </form>
</div>
<?= $this->endSection() ?>
