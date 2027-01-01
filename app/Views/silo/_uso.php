<?php
/**
 * Lo que ocupa una unidad: cifra, barra y lo que queda libre.
 *
 * @var ?int $usado  null en un espejo: no se apunta aparte, tiene lo del Maestro
 * @var ?int $cap
 * @var bool $excede
 */
?>
<?php if ($usado === null): ?>
    <div class="su-uso"><span><?= $cap ? 'Disco de ' . esc(silo_tamano_corto($cap)) : 'Sin medir' ?></span></div>
<?php else: ?>
    <div class="su-uso <?= $excede ? 'excede' : '' ?>" title="<?= esc(silo_formatear_tamano($usado ?: null)) ?><?= $cap ? ' de ' . esc(silo_formatear_tamano($cap)) : '' ?>">
        <?php if ($cap): ?><i><i style="width: <?= min(100, round($usado / $cap * 100, 1)) ?>%"></i></i><?php endif; ?>
        <span><b><?= esc(silo_tamano_corto($usado)) ?></b><?= $cap ? ' de ' . esc(silo_tamano_corto($cap)) : ' ocupados' ?></span>
        <?php if ($cap): ?><span><?= $excede ? 'Se pasa ' . esc(silo_tamano_corto($usado - $cap)) : esc(silo_tamano_corto($cap - $usado)) . ' libres' ?></span><?php endif; ?>
    </div>
<?php endif; ?>
