<?php
/** Lo que se apunta a mano a diario, siempre a un toque desde la cabecera de cualquier módulo. Solo para admin. */
use App\Libraries\MenuPrincipal;

if (! logged_in() || ! in_groups('admin')) {
    return;
}
$modulos = array_column(MenuPrincipal::modulos(), null, 'ruta');
$activo  = MenuPrincipal::activo();
?>
<link href="<?= base_url('assets/css/cabecera.css') ?>?v=<?= (int) @filemtime(FCPATH . 'assets/css/cabecera.css') ?>" rel="stylesheet">
<div class="cab-d d-print-none" role="group" aria-label="Apuntar">
    <?php foreach (['tareas', 'loops', 'notas', 'journal'] as $r): $m = $modulos[$r]; ?>
        <a href="<?= site_url($r) ?>" title="<?= esc($m['titulo'], 'attr') ?>" aria-label="<?= esc($m['titulo'], 'attr') ?>"<?= $r === $activo ? ' class="on" aria-current="true"' : '' ?>><i class="bi <?= $m['icono'] ?>" aria-hidden="true"></i><span><?= esc($m['titulo']) ?></span></a>
    <?php endforeach; ?>
</div>
