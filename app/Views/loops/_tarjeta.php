<?php
/** Una tarjeta: calor (si lo tocas) y progreso (si avanza), por separado. $grande = la propuesta. */
use App\Libraries\LoopsServicio as L;

$o = $l['objetivo'];
?>
<article class="lo-tarj c-<?= $l['calor'] ?><?= $grande ? ' grande' : '' ?>">
    <header>
        <button type="button" class="lo-nom" data-abre="lo-<?= $l['id'] ?>"><?= esc($l['nombre']) ?></button>
        <span class="lo-calor"><?= L::CALORES[$l['calor']] ?></span>
    </header>
    <p class="lo-cuando"><?= $l['ultimo'] ? 'Última vez: ' . L::hace($l['dias']) : 'Aún sin ninguna vuelta' ?><?= $l['vuelta_minima'] ? ' · basta con ' . esc(mb_strtolower($l['vuelta_minima'])) : '' ?></p>

    <?php if ($l['marcapaginas']): ?>
        <p class="lo-marca"><i class="bi bi-bookmark-fill" aria-hidden="true"></i><span><span class="visually-hidden">Toca: </span><?= nl2br(esc($l['marcapaginas'])) ?></span></p>
    <?php endif; ?>

    <?php if ($o): ?>
        <div class="lo-obj">
            <div class="lo-obj-t"><span><?= esc($o['titulo']) ?></span>
                <?php if ($o['actual'] !== null): ?><b class="fv-mono"><?= L::num($o['actual'], $o['div']) ?> → <?= L::num((int) $o['valor_meta'], $o['div']) ?></b><?php endif; ?></div>
            <?php if ($o['pct'] !== null): ?>
                <div class="lo-barra" role="progressbar" aria-valuenow="<?= $o['pct'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Progreso del objetivo"><i style="width:<?= $o['pct'] ?>%"></i></div>
            <?php endif; ?>
            <?php if ($o['llegado']): ?>
                <form class="lo-fin" method="post" action="<?= $u('objetivos/' . $o['id'] . '/cerrar') ?>">
                    <input type="hidden" name="como" value="cumplido">
                    <b>Objetivo cumplido. ¿Y ahora?</b>
                    <button class="ta-chip" name="despues" value="siguiente">Siguiente objetivo</button>
                    <button class="ta-chip" name="despues" value="">Seguir sin objetivo</button>
                    <button class="ta-chip" name="despues" value="pausa">Pausar el loop</button>
                </form>
            <?php elseif ($o['pasado']): ?>
                <div class="lo-fin">
                    <b>La fecha que pusiste ya pasó. ¿Qué hacemos?</b>
                    <form method="post" action="<?= $u('objetivos/' . $o['id'] . '/ampliar') ?>"><button class="ta-chip">Dos semanas más</button></form>
                    <button type="button" class="ta-chip" data-abre="lo-<?= $l['id'] ?>">Reducirlo</button>
                    <form method="post" action="<?= $u('objetivos/' . $o['id'] . '/cerrar') ?>"><button class="ta-chip" name="como" value="soltado">Soltarlo</button></form>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="lo-pie">
        <form method="post" action="<?= $u($l['id'] . '/vuelta') ?>"><button class="fv-btn<?= $grande ? ' fv-btn-pri' : '' ?>"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Vuelta dada</button></form>
        <?php if ($l['enlace']): ?><a class="fv-btn" href="<?= site_url($l['enlace']) ?>">Ir a ello</a><?php endif; ?>
        <button type="button" class="ta-ib" data-abre="lo-<?= $l['id'] ?>" title="Afinar" aria-label="Afinar «<?= esc($l['nombre'], 'attr') ?>»"><i class="bi bi-sliders"></i></button>
    </div>
</article>
