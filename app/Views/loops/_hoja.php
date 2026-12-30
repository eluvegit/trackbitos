<?php
/** Hoja de un loop: objetivo, cola, historial y ajustes. */
use App\Libraries\LoopsServicio as L;
use App\Libraries\MenuPrincipal;

$o = $l['objetivo'];
?>
<dialog class="ta-hoja" id="lo-<?= $l['id'] ?>" aria-label="<?= esc($l['nombre'], 'attr') ?>">
<div class="fv ta lo">
    <div class="ta-hcab"><b><?= esc($l['nombre']) ?></b><button type="button" class="ta-ib" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>

    <section class="ta-sec">
        <h3>Objetivo en marcha</h3>
        <?php if ($o): ?>
            <form class="ta-sec" method="post" action="<?= $u('objetivos/' . $o['id']) ?>">
                <?= view('loops/_objetivo', ['o' => $o, 'l' => $l, 'libros' => $libros], ['saveData' => false]) ?>
                <button class="fv-btn">Guardar objetivo</button>
            </form>
            <form class="ta-chips" method="post" action="<?= $u('objetivos/' . $o['id'] . '/cerrar') ?>">
                <button class="ta-chip" name="como" value="cumplido"><i class="bi bi-check-lg"></i> Cumplido</button>
                <button class="ta-chip" name="como" value="soltado">Soltarlo</button>
            </form>
        <?php else: ?>
            <p class="ta-ayuda">Ninguno. El loop funciona igual solo con su ritmo.</p>
        <?php endif; ?>
        <?php foreach ($l['cola'] as $c): ?>
            <div class="lo-quieto"><span class="lo-nom"><?= esc($c['titulo']) ?></span>
                <?php if (! $o): ?><form method="post" action="<?= $u('objetivos/' . $c['id'] . '/activar') ?>"><button class="ta-chip">Empezar</button></form><?php endif; ?>
                <form method="post" action="<?= $u('objetivos/' . $c['id'] . '/borrar') ?>"><button class="ta-ib" aria-label="Quitar de la cola"><i class="bi bi-x-lg"></i></button></form>
            </div>
        <?php endforeach; ?>
        <details class="lo-aparte"<?= $o || $l['cola'] ? '' : ' open' ?>>
            <summary><?= $o ? 'Poner otro en la cola' : 'Nuevo objetivo' ?></summary>
            <form class="ta-sec" method="post" action="<?= $u($l['id'] . '/objetivos') ?>">
                <?= view('loops/_objetivo', ['o' => null, 'l' => $l, 'libros' => $libros], ['saveData' => false]) ?>
                <button class="fv-btn"><?= $o ? 'Añadir a la cola' : 'Empezar objetivo' ?></button>
            </form>
        </details>
    </section>

    <form class="ta-sec" method="post" action="<?= $u($l['id']) ?>">
        <h3>El loop</h3>
        <label class="lo-et">Nombre<input class="fv-input" name="nombre" maxlength="150" required value="<?= esc($l['nombre'], 'attr') ?>"></label>
        <label class="lo-et">Por dónde ibas<textarea class="ta-notas" name="marcapaginas" rows="2"><?= esc($l['marcapaginas'] ?? '') ?></textarea></label>
        <div class="lo-dos">
            <label class="lo-et">Cada cuántos días<input class="fv-input" type="number" name="ritmo_dias" min="1" max="365" value="<?= (int) $l['ritmo_dias'] ?>"></label>
            <label class="lo-et">Vuelta mínima<input class="fv-input" name="vuelta_minima" maxlength="255" value="<?= esc($l['vuelta_minima'] ?? '', 'attr') ?>" placeholder="15 minutos"></label>
        </div>
        <div class="lo-dos">
            <label class="lo-et">Tipo<select class="fv-input" name="tipo"><?php foreach (L::TIPOS as $k => $n): ?><option value="<?= $k ?>"<?= $k === $l['tipo'] ? ' selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select></label>
            <label class="lo-et">Se cuenta con<select class="fv-input" name="fuente"><option value="">Lo apunto yo</option><?php foreach (L::FUENTES as $k => $f): ?><option value="<?= $k ?>"<?= $k === $l['fuente'] ? ' selected' : '' ?>><?= esc($f['nombre']) ?></option><?php endforeach; ?></select></label>
        </div>
        <?php if (! $l['fuente']): ?>
            <label class="lo-et">«Ir a ello» abre<select class="fv-input" name="modulo"><option value="">Nada</option><?php foreach (MenuPrincipal::modulos() as $m): if ($m['ruta'] !== 'loops'): ?><option value="<?= $m['ruta'] ?>"<?= $m['ruta'] === $l['modulo'] ? ' selected' : '' ?>><?= esc($m['titulo']) ?></option><?php endif; endforeach; ?></select></label>
        <?php endif; ?>
        <details class="lo-aparte">
            <summary>Tareas de Journal que lo calientan <span class="fv-mono"><?= count($l['ids_tareas']) ?></span></summary>
            <div class="lo-tareas">
                <?php $marcadas = array_flip($l['ids_tareas']); usort($tareas, static fn ($a, $b) => isset($marcadas[$b['id']]) <=> isset($marcadas[$a['id']])); ?>
                <?php foreach ($tareas as $t): ?>
                    <label><input type="checkbox" name="tareas_journal[]" value="<?= $t['id'] ?>"<?= isset($marcadas[$t['id']]) ? ' checked' : '' ?>> <span><?= esc($t['title']) ?> <small><?= esc($t['category']) ?></small></span></label>
                <?php endforeach; ?>
            </div>
        </details>
        <button class="fv-btn">Guardar loop</button>
    </form>

    <?php if ($l['cerrados'] || $l['vueltas']): ?>
        <section class="ta-sec">
            <h3>Historial</h3>
            <?php foreach ($l['cerrados'] as $c): ?>
                <p class="lo-hist"><b><?= $c['estado'] === 'cumplido' ? 'Cumplido' : 'Soltado' ?></b> <?= esc($c['titulo']) ?> <small><?= date('d/m/Y', strtotime($c['cerrado_at'])) ?></small></p>
            <?php endforeach; ?>
            <?php $div = $o['div'] ?? (L::FUENTES[$l['fuente'] ?? '']['div'] ?? 1); foreach (array_slice($l['vueltas'], 0, 12) as $x): ?>
                <p class="lo-hist"><small><?= date('d/m/Y', strtotime($x['fecha'])) ?></small> <?= $x['avance'] ? '<b>' . ($x['avance'] > 0 ? '+' : '') . L::num((int) $x['avance'], $x['medida'] === null ? 1 : $div) . '</b> ' : '' ?><?= $x['minutos'] ? $x['minutos'] . ' min ' : '' ?><?= esc($x['nota'] ?? '') ?></p>
            <?php endforeach; ?>
            <?php if (count($l['vueltas']) > 12): ?><p class="ta-ayuda">Y <?= count($l['vueltas']) - 12 ?> vueltas más.</p><?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($l['estado'] === 'retirado'): ?>
        <form class="ta-hpie" method="post" action="<?= $u($l['id'] . '/borrar') ?>" data-seguro="¿Borrar el loop y todo su historial?"><span>Está retirado.</span><button>Borrar para siempre</button></form>
    <?php else: ?>
        <form class="ta-chips" method="post" action="<?= $u($l['id'] . '/apartar') ?>">
            <?php if ($l['estado'] === 'activo'): ?><button class="ta-chip" name="estado" value="pausa">Pausar</button><?php endif; ?>
            <button class="ta-chip" name="estado" value="retirado">Retirar</button>
        </form>
    <?php endif; ?>
</div>
</dialog>
