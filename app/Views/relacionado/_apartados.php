<div data-rl-texto="">
    <p class="rl-vacio">Elige un apartado del Journal o escribe arriba.</p>
    <div class="rl-chips">
        <?php foreach ($categorias as $c): ?><button type="button" data-rel="categoria:<?= (int) $c['id'] ?>"><i style="background:<?= esc($c['color'] ?? '#666', 'attr') ?>"></i><?= esc($c['name']) ?></button><?php endforeach; ?>
    </div>
</div>
