<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
use App\Libraries\LoopsServicio as L;

$v = static fn (string $f) => base_url('assets/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/' . $f) ?: 1);
$u = static fn (string $r) => site_url('loops/' . $r);
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $v('css/ficha-variante.css') ?>">
<link rel="stylesheet" href="<?= $v('css/recordatorios.css') ?>">
<link rel="stylesheet" href="<?= $v('css/tareas.css') ?>">
<link rel="stylesheet" href="<?= $v('css/loops.css') ?>">

<div class="fv rc ta lo" id="loops" data-abrir="<?= $abrir !== '' ? 'lo-' . esc($abrir, 'attr') : '' ?>">
    <div class="ta-cab">
        <h1>Loops</h1>
        <div class="fv-acciones"><button type="button" class="fv-btn" data-abre="lo-nuevo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuevo loop</button></div>
    </div>

    <?php if ($e = session()->getFlashdata('error')): ?><div class="fv-flash fv-flash-err" role="alert"><?= esc($e) ?></div><?php endif; ?>

    <?php foreach ($avisos as $a): ?>
        <div class="lo-hecho<?= $a['hito'] ? ' hito' : '' ?>" role="status">
            <i class="bi bi-gear-wide-connected" aria-hidden="true"></i>
            <p><b><?= $a['hito'] ? 'Hito: ' . esc($a['hito']) : ($a['sumado'] ? '+' . esc($a['sumado']) : 'Te has puesto') ?></b>
                <span><?= esc($a['nombre']) ?>: <?php if ($a['sumado']): ?><?= $a['hito'] ? '+' . esc($a['sumado']) . ', ' : '' ?>llevas <?= esc($a['llevas']) ?>.<?= $a['acabado'] ? ' No queda nada.' : '' ?><?php else: ?>ya van <?= $a['puestas'] === 1 ? '1 día' : $a['puestas'] . ' días' ?>.<?php endif; ?></span></p>
            <form method="post" action="<?= $u('tiradas/' . $a['id'] . '/quitar') ?>"><button class="ta-chip">Deshacer</button></form>
        </div>
    <?php endforeach; ?>

    <?php if (! $estado['vivos']): ?>
        <p class="lo-vacio">Aquí va lo que nunca se acaba: dibujar, repasar el correo, moverte. Crea el primero y ve sumando.</p>
    <?php endif; ?>

    <?php foreach ($estado['vivos'] as $l): ?>
        <article class="lo-tarj">
            <button type="button" class="lo-abre" data-abre="lo-<?= $l['id'] ?>">
                <span class="lo-nom"><?= esc($l['nombre']) ?></span>
                <span class="lo-total"><?= esc(L::cuanto($l['total'], $l['unidad'])) ?></span>
                <span class="lo-dato"><?= $l['ultima'] ? 'Te pusiste ' . L::hace($l['dias']) : 'Aún no te has puesto' ?></span>
                <?php if ($l['quedan'] !== null): ?><span class="lo-dato der"><?= (int) $l['quedan'] ? 'Quedan ' . esc(L::cuanto((int) $l['quedan'], $l['unidad'])) : 'No queda nada' ?></span><?php endif; ?>
            </button>
            <div class="lo-barra" role="progressbar" aria-valuenow="<?= $l['pct'] ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Hacia el siguiente hito"><i style="width:<?= $l['pct'] ?>%"></i></div>
            <p class="lo-sub"><?= $l['suma'] ? 'Último avance: ' . esc(L::cuanto((int) $l['suma']['cantidad'], $l['unidad'])) . ', ' . L::hace(L::dias($l['suma']['fecha'])) . '. ' : '' ?>Siguiente hito: <?= esc(L::cuanto($l['hito'], $l['unidad'])) ?></p>
            <div class="lo-pie">
                <?php if ($l['dias'] === 0): ?>
                    <span class="lo-ya"><i class="bi bi-check-lg" aria-hidden="true"></i> Hoy te has puesto</span>
                <?php else: ?>
                    <form method="post" action="<?= $u($l['id'] . '/ponerse') ?>"><button class="fv-btn fv-btn-pri">Me he puesto</button></form>
                <?php endif; ?>
                <?php if ($l['ir']): ?>
                    <a class="fv-btn der" href="<?= site_url($l['ir']['ruta']) ?>"><?= $l['ir']['texto'] ?></a>
                <?php else: ?>
                    <form class="lo-suma der" method="post" action="<?= $u($l['id'] . '/sumar') ?>">
                        <label><input class="fv-input" type="number" name="cantidad" min="1" max="1000000" required inputmode="numeric" value="<?= $l['propone'] ?>" aria-label="Cuánto has avanzado en <?= esc($l['nombre'], 'attr') ?>"><?= $l['horas'] ? ' min' : '' ?></label>
                        <button class="fv-btn">Sumar</button>
                    </form>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>

    <?php if ($estado['archivados']): ?>
        <details class="lo-aparte">
            <summary>Archivados <span class="fv-mono"><?= count($estado['archivados']) ?></span></summary>
            <?php foreach ($estado['archivados'] as $l): ?>
                <div class="lo-quieto">
                    <span><?= esc($l['nombre']) ?> <small><?= esc(L::cuanto($l['total'], $l['unidad'])) ?></small></span>
                    <form method="post" action="<?= $u($l['id'] . '/archivar') ?>"><button class="ta-chip">Recuperar</button></form>
                    <form method="post" action="<?= $u($l['id'] . '/borrar') ?>" data-seguro="¿Borrar el loop y todas sus tiradas?"><button class="ta-ib" aria-label="Borrar «<?= esc($l['nombre'], 'attr') ?>»"><i class="bi bi-trash"></i></button></form>
                </div>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
</div>

<dialog class="ta-hoja" id="lo-nuevo" aria-label="Nuevo loop">
    <div class="fv ta lo">
        <div class="ta-hcab"><b>Nuevo loop</b><button type="button" class="ta-ib" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>
        <form class="ta-sec" method="post" action="<?= $u('crear') ?>" autocomplete="off">
            <?= view('loops/_campos', ['l' => null, 'journal' => $journal], ['saveData' => false]) ?>
            <button class="fv-btn fv-btn-pri">Crear</button>
        </form>
    </div>
</dialog>

<?php foreach ($estado['vivos'] as $l): ?>
<dialog class="ta-hoja" id="lo-<?= $l['id'] ?>" aria-label="<?= esc($l['nombre'], 'attr') ?>">
    <div class="fv ta lo">
        <div class="ta-hcab"><b><?= esc($l['nombre']) ?></b><button type="button" class="ta-ib" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>
        <form class="ta-sec" method="post" action="<?= $u((string) $l['id']) ?>" autocomplete="off">
            <?= view('loops/_campos', ['l' => $l, 'journal' => $journal], ['saveData' => false]) ?>
            <button class="fv-btn fv-btn-pri">Guardar</button>
        </form>
        <?php if ($l['hitos']): ?>
            <section class="ta-sec">
                <h3>Hitos</h3>
                <ul class="lo-hitos"><?php foreach (array_reverse($l['hitos']) as $h): ?><li><b><?= esc(L::cuanto($h['valor'], $l['unidad'])) ?></b> <?= date('d/m/Y', strtotime(L::dia($h['fecha']))) ?></li><?php endforeach; ?></ul>
            </section>
        <?php endif; ?>
        <?php if ($l['tiradas']): ?>
            <section class="ta-sec">
                <h3>Tiradas</h3>
                <p class="ta-ayuda">Te has puesto <?= $l['puestas'] === 1 ? '1 día' : $l['puestas'] . ' días' ?>.</p>
                <?php foreach (array_slice($l['tiradas'], 0, 15) as $t): ?>
                    <div class="lo-quieto">
                        <span><?= (int) $t['cantidad'] ? '+' . esc(L::cuanto((int) $t['cantidad'], $l['unidad'])) : 'Me puse' ?> <small><?= date('d/m/Y', strtotime(L::dia($t['fecha']))) ?></small></span>
                        <?php if ($t['id']): ?><form method="post" action="<?= $u('tiradas/' . $t['id'] . '/quitar') ?>"><input type="hidden" name="seguir" value="1"><button class="ta-ib" aria-label="Quitar esta tirada"><i class="bi bi-x-lg"></i></button></form><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (count($l['tiradas']) > 15): ?><p class="ta-ayuda">Y <?= count($l['tiradas']) - 15 ?> más antiguas.</p><?php endif; ?>
            </section>
        <?php endif; ?>
        <form method="post" action="<?= $u($l['id'] . '/archivar') ?>"><button class="ta-chip" name="si" value="1">Archivar</button></form>
    </div>
</dialog>
<?php endforeach; ?>

<script src="<?= $v('js/loops.js') ?>"></script>
<?= $this->endSection() ?>
