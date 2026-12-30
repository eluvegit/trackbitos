<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
use App\Libraries\LoopsServicio as L;

$v     = static fn (string $f) => base_url('assets/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/' . $f) ?: 1);
$u     = static fn (string $r) => site_url('loops/' . $r);
$todos = array_column(array_merge($estado['activo'], $estado['pausa'], $estado['retirado']), null, 'id');
$prop  = $todos[$estado['propuesta'] ?? 0] ?? null;
$datos = ['u' => $u, 'tareas' => $tareas, 'libros' => $libros];
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $v('css/ficha-variante.css') ?>">
<link rel="stylesheet" href="<?= $v('css/recordatorios.css') ?>">
<link rel="stylesheet" href="<?= $v('css/tareas.css') ?>">
<link rel="stylesheet" href="<?= $v('css/loops.css') ?>">

<div class="fv rc ta lo" id="loops">
    <div class="ta-cab">
        <h1>Loops</h1>
        <span class="lo-cupo"><?= count($estado['activo']) ?> de <?= L::MAX_ACTIVOS ?> activos</span>
    </div>

    <?php foreach (['success' => 'ok', 'error' => 'err'] as $k => $c): if ($t = session()->getFlashdata($k)): ?>
        <div class="fv-flash fv-flash-<?= $c ?>" role="status"><?= esc($t) ?></div>
    <?php endif; endforeach; ?>

    <?php if ($prop): ?>
        <?= view('loops/_tarjeta', ['l' => $prop, 'grande' => true] + $datos, ['saveData' => false]) ?>
    <?php elseif ($estado['activo']): ?>
        <p class="lo-calma">Todo está caliente. Hoy no te pide nada ninguno.</p>
    <?php else: ?>
        <p class="lo-calma">No hay ningún loop activo. Escribe abajo algo que nunca se acaba, como «aprender Blender».</p>
    <?php endif; ?>

    <?php $resto = array_filter($estado['activo'], static fn ($l) => ! $prop || $l['id'] !== $prop['id']); ?>
    <?php if ($resto): ?>
        <section class="lo-lista" aria-label="El resto">
            <?php foreach ($resto as $l): ?>
                <?= view('loops/_tarjeta', ['l' => $l, 'grande' => false] + $datos, ['saveData' => false]) ?>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php foreach (['pausa' => 'En pausa', 'retirado' => 'Retirados'] as $e => $nombre): if ($estado[$e]): ?>
        <details class="lo-aparte">
            <summary><?= $nombre ?> <span class="fv-mono"><?= count($estado[$e]) ?></span></summary>
            <?php foreach ($estado[$e] as $l): ?>
                <div class="lo-quieto">
                    <button type="button" class="lo-nom" data-abre="lo-<?= $l['id'] ?>"><?= esc($l['nombre']) ?></button>
                    <form method="post" action="<?= $u($l['id'] . '/activar') ?>"><button class="ta-chip">Activar</button></form>
                </div>
            <?php endforeach; ?>
        </details>
    <?php endif; endforeach; ?>

    <form class="ta-alta" method="post" action="<?= $u('crear') ?>" autocomplete="off">
        <input class="fv-input" name="nombre" maxlength="150" required enterkeyhint="done" placeholder="Algo que nunca se acaba" aria-label="Loop nuevo">
        <button class="fv-btn fv-btn-pri" aria-label="Añadir"><i class="bi bi-plus-lg"></i></button>
    </form>
</div>

<?php foreach ($todos as $l): ?>
    <?= view('loops/_hoja', ['l' => $l] + $datos, ['saveData' => false]) ?>
<?php endforeach; ?>

<?php if ($vuelta && ($l = $todos[$vuelta['loop_id']] ?? null)): $o = $l['objetivo']; ?>
<dialog class="ta-hoja" data-ya aria-label="Vuelta dada">
    <div class="fv ta lo">
        <div class="ta-hcab"><b>Vuelta dada a «<?= esc($l['nombre']) ?>»</b><button type="button" class="ta-ib" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>
        <?php if ($vuelta['avance'] !== null && $o && $o['auto']): ?>
            <p class="lo-avance"><b><?= ($vuelta['avance'] > 0 ? '+' : '') . L::num((int) $vuelta['avance'], $o['div']) ?></b> <?= esc($o['unidad']) ?> desde la última vuelta</p>
        <?php else: ?>
            <p class="ta-ayuda">Ya está apuntada. Lo de abajo es opcional.</p>
        <?php endif; ?>
        <form class="ta-sec" method="post" action="<?= $u('vueltas/' . $vuelta['id']) ?>">
            <label class="lo-et" for="loDespues">¿Qué toca después?</label>
            <textarea class="ta-notas" id="loDespues" name="despues" rows="2" maxlength="500"><?= esc($l['marcapaginas'] ?? '') ?></textarea>
            <div class="lo-dos">
                <label class="lo-et">Minutos<input class="fv-input" type="number" name="minutos" min="1" max="1440" inputmode="numeric" value="<?= esc($vuelta['minutos'] ?? '') ?>"></label>
                <?php if ($o && $o['forma'] === 'nivel' && ! $o['auto']): ?>
                    <label class="lo-et">Avance (−20, +3…)<input class="fv-input" type="number" name="avance" value="<?= esc($vuelta['avance'] ?? '') ?>"></label>
                <?php endif; ?>
            </div>
            <button class="fv-btn fv-btn-pri">Guardar</button>
        </form>
        <form class="ta-hpie" method="post" action="<?= $u('vueltas/' . $vuelta['id'] . '/borrar') ?>"><span>¿Ha sido sin querer?</span><button>Deshacer la vuelta</button></form>
    </div>
</dialog>
<?php endif; ?>

<?php if ($activar && ($l = $todos[$activar] ?? null) && $l['estado'] !== 'activo'): ?>
<dialog class="ta-hoja" data-ya aria-label="Elige cuál pausar">
    <div class="fv ta lo">
        <div class="ta-hcab"><b>Ya tienes <?= L::MAX_ACTIVOS ?> activos</b><button type="button" class="ta-ib" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>
        <p class="ta-ayuda">«<?= esc($l['nombre']) ?>» está en pausa. Para activarlo, elige cuál le deja el sitio; no pierde nada por pausarse.</p>
        <form class="lo-elige" method="post" action="<?= $u($l['id'] . '/activar') ?>">
            <?php foreach ($estado['activo'] as $a): ?>
                <button class="ta-chip" name="pausar" value="<?= $a['id'] ?>">Pausar «<?= esc($a['nombre']) ?>»</button>
            <?php endforeach; ?>
        </form>
        <button type="button" class="fv-btn" data-cerrar>Dejarlo en pausa</button>
    </div>
</dialog>
<?php endif; ?>

<script>document.getElementById('loops').dataset.abrir = <?= json_encode($abrir ? 'lo-' . $abrir : '') ?>;</script>
<script src="<?= $v('js/loops.js') ?>"></script>
<?= $this->endSection() ?>
