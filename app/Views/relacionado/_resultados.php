<?php $visibles = 5; ?>
<div data-rl-texto="<?= esc($r['texto'] ?? '', 'attr') ?>">
    <?php if ($r === null): ?>
        <p class="rl-vacio">Ese elemento ya no existe.</p>
    <?php elseif (! $r['secciones']): ?>
        <p class="rl-vacio">No he encontrado nada relacionado. Prueba arriba con otras palabras.</p>
    <?php else: ?>
        <?php foreach ($r['secciones'] as $s): ?>
            <section class="rl-sec">
                <h3><?= esc($s['titulo']) ?> <span><?= count($s['filas']) ?></span></h3>
                <?php foreach ($s['filas'] as $i => $f): ?>
                    <a class="rl-fila" href="<?= esc($f['url'], 'attr') ?>"<?= $f['externo'] ? ' target="_blank" rel="noopener"' : '' ?><?= $i >= $visibles ? ' hidden' : '' ?>>
                        <i class="bi <?= $s['icono'] ?>"></i>
                        <span class="t"><b><?= esc($f['titulo']) ?></b><?php if ($f['sub'] !== ''): ?><small><?= esc($f['sub']) ?></small><?php endif; ?></span>
                        <?php if ($f['externo']): ?><i class="bi bi-box-arrow-up-right ext"></i><?php endif; ?>
                    </a>
                <?php endforeach; ?>
                <?php if (count($s['filas']) > $visibles): ?><button type="button" class="rl-mas" data-rl-mas>Ver <?= count($s['filas']) - $visibles ?> más</button><?php endif; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
