<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
/**
 * Inspiración — tableros.
 *
 * @var array $tableros
 * @var array $minis tablero_id => [mini…]
 */
use App\Services\InspiracionServicio;
?>
<div class="fv rc in">
    <?= view('inspiracion/_cabecera', [
        'activa' => 'tableros',
        'migas'  => ['Tableros' => null],
        'titulo' => 'Tableros',
        'sub'    => 'Elige imágenes en la galería, llévalas a un tablero y colócalas como quieras',
    ]) ?>
    <div class="in-tableros">
        <?php foreach ($tableros as $t): $m = $minis[$t['id']] ?? []; ?>
            <a class="in-tablero-t" href="<?= site_url('inspiracion/tableros/' . $t['id']) ?>">
                <div class="in-collage n<?= min(4, count($m)) ?>">
                    <?php foreach (array_slice($m, 0, 4) as $x): ?><img src="<?= InspiracionServicio::url($x) ?>" alt="" loading="lazy"><?php endforeach; ?>
                    <?php if (!$m): ?><i class="bi bi-images"></i><?php endif; ?>
                </div>
                <b><?= esc($t['nombre']) ?></b><small><?= count($m) ?> <?= count($m) === 1 ? 'imagen' : 'imágenes' ?></small>
            </a>
        <?php endforeach; ?>
        <form class="in-tablero-t in-nuevo rc-form" method="post" action="<?= site_url('inspiracion/tableros/crear') ?>">
            <label class="rc-campo"><span>Tablero nuevo</span><input class="fv-input" name="nombre" maxlength="120" required placeholder="Sesión otoño, taberna…"></label>
            <button class="fv-btn"><i class="bi bi-plus-lg"></i>Crear</button>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
