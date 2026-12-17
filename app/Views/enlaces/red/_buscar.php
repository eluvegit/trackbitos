<?php /** @var array $grupos · @var array $enlaces · @var string $q — resultados sin IA mientras se escribe */ ?>
<?php if (!$grupos && !$enlaces): ?>
    <p class="er-nada">No encuentro esas palabras. Pulsa «Dime qué tengo» y lo busco por lo que significa.</p>
<?php else: ?>
    <?php if ($grupos): ?>
        <h3 class="er-h3">Grupos que te pueden servir</h3>
        <div class="er-sigue"><?php foreach ($grupos as $g): ?><a class="en-chip" href="<?= site_url('enlaces/descubre/grupo/' . $g['id']) ?>"><?= esc($g['nombre']) ?> <small><?= (int) $g['total'] ?></small></a><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($enlaces): ?>
        <h3 class="er-h3">Enlaces que coinciden</h3>
        <div class="er-rejilla"><?php foreach (array_slice($enlaces, 0, 8, true) as $e) echo red_item($e); ?></div>
    <?php endif; ?>
<?php endif; ?>
