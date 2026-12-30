<?php foreach (\App\Controllers\Resumen::pendiente() ?? [] as [$ruta, $texto]): ?>
    <?php if ($clasico): ?>
        <a class="alert alert-secondary d-flex align-items-center gap-2 py-2 px-3 small text-decoration-none" href="<?= site_url($ruta) ?>"><i class="bi bi-stars"></i><span><strong><?= esc($texto) ?></strong><br>Mira todo lo que has hecho</span></a>
    <?php else: ?>
        <a class="tb-aviso" href="<?= site_url($ruta) ?>"><i class="bi bi-stars"></i><div><b><?= esc($texto) ?></b><br>Mira todo lo que has hecho</div></a>
    <?php endif; ?>
<?php endforeach; ?>
