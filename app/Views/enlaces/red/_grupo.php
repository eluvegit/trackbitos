<?php /** @var array $g grupo con tema y total; $g['muestra'] opcional */ ?>
<a class="er-grupo" href="<?= site_url('enlaces/descubre/grupo/' . $g['id']) ?>">
    <?php if (!empty($conTema)): ?><small><?= esc($g['tema']) ?></small><?php endif; ?>
    <b><?= esc($g['nombre']) ?></b>
    <span><?= esc($g['para_que']) ?></span>
    <?php if (!empty($g['muestra'])): ?><ul><?php foreach ($g['muestra'] as $m): ?><li><?= esc($m['titulo']) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <em><?= (int) $g['total'] ?> enlaces<?= $g['abierto_at'] ? '' : ' · sin abrir' ?></em>
</a>
