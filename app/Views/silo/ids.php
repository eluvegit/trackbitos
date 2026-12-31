<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * ID que no tienen carpeta: los reservados que faltan por meter y los huecos
 * de la numeración, primero los que no tienen motivo.
 *
 * @var array $huecos     SiloIdService::huecos()
 * @var array $reservadas SiloIdService::reservadas()
 */
$sin      = array_filter($huecos, static fn ($h) => ($h['motivo'] ?? '') === '');
$con      = array_filter($huecos, static fn ($h) => ($h['motivo'] ?? '') !== '');
$sinId    = static fn (?string $nombre, string $id): string => trim(preg_replace('/^' . preg_quote($id, '/') . '\s+/', '', (string) $nombre));
$motivos  = ['Repetida', 'Número saltado', 'Borrada a propósito'];
$formular = static function (array $h, bool $falta) use ($motivos): string {
    $id = esc($h['id'], 'attr');
    $f  = '<form class="sv-motivo" method="post" action="' . site_url('silo/ids/' . $h['id']) . '">' . csrf_field()
        . '<div class="sv-linea"><input class="fv-input" name="motivo" maxlength="500" value="' . esc((string) $h['motivo'], 'attr') . '" placeholder="¿Por qué no está?" aria-label="Motivo del ' . $id . '">'
        . '<button class="fv-btn ' . ($falta ? 'fv-btn-pri' : '') . '">Guardar</button></div><div class="sv-chips">';
    foreach ($motivos as $m) {
        $f .= '<button type="button" class="sv-chip" data-motivo="' . $m . '">' . $m . '</button>';
    }

    return $f . '</div></form>';
};
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <nav class="fv-crumbs">
                <a href="<?= site_url('silo') ?>">Silo</a><i class="bi bi-chevron-right"></i>
                <a href="<?= site_url('silo/avisos') ?>">Avisos</a><i class="bi bi-chevron-right"></i>
                <span class="t1">ID sin carpeta</span>
            </nav>
            <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('silo/ayuda/sesion#hueco') ?>"><i class="bi bi-question-circle"></i>Ayuda</a></div>
        </div>
        <div class="sv-titular">
            <h1>ID sin carpeta</h1>
            <a class="fv-btn" href="<?= site_url('silo/nueva') ?>"><i class="bi bi-plus-lg"></i>Nueva sesión</a>
        </div>
    </div>

    <?php if (session('success')): ?><div class="fv-flash fv-flash-ok" role="status"><i class="bi bi-check-circle"></i><?= esc(session('success')) ?></div><?php endif; ?>
    <?php if (session('error')): ?><div class="fv-flash fv-flash-err" role="alert"><i class="bi bi-exclamation-triangle"></i><?= esc(session('error')) ?></div><?php endif; ?>

    <div class="sv-grupos">
    <?php if ($reservadas): ?>
        <section class="sv-grupo" style="--n: <?= min(3, count($reservadas)) ?>">
            <h2>Preparadas, sin meter todavía <span><?= count($reservadas) ?></span></h2>
            <p class="sv-nota">Entra para ver su comando, corregirla o anularla.</p>
            <div class="sv-ids">
                <?php foreach ($reservadas as $r): ?>
                    <a class="sv-panel sv-item" href="<?= site_url('silo/nueva/' . $r['id_negocio']) ?>">
                        <span class="sv-num"><?= esc($r['id_negocio']) ?><i class="bi bi-arrow-right"></i></span>
                        <span class="sv-que"><?= esc($sinId($r['nombre'], $r['id_negocio'])) ?></span>
                        <small>Reservado el <?= esc(date('d/m/Y', strtotime((string) $r['creado_en']))) ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($sin): ?>
        <section class="sv-grupo" style="--n: <?= min(3, count($sin)) ?>">
            <h2>Sin explicar <span class="ojo"><?= count($sin) ?></span></h2>
            <p class="sv-nota">Si fue un descuido, recupérala de un USB. Si no, apunta qué pasó.</p>
            <div class="sv-ids">
                <?php foreach ($sin as $h): ?>
                    <div class="sv-panel sv-item destaca" id="id-<?= esc($h['id'], 'attr') ?>">
                        <span class="sv-num"><?= esc($h['id']) ?><?= $h['hasta'] ? '–' . esc($h['hasta']) : '' ?></span>
                        <?php if ($h['hasta']): ?>
                            <span class="sv-que">Son muchos números seguidos.</span>
                            <p class="sv-nota">Seguramente la carpeta que va justo después tiene el ID mal puesto. Corrígelo en <code>J:\</code> y ejecuta <code>silo</code>.</p>
                        <?php else: ?>
                            <span class="sv-que <?= $h['nombre'] ? '' : 'nada' ?>"><?= $h['nombre'] ? esc($sinId($h['nombre'], $h['id'])) : 'No consta qué era' ?></span>
                            <?php if ($h['baja_en']): ?><small>Desapareció el <?= esc(date('d/m/Y', strtotime($h['baja_en']))) ?></small><?php endif; ?>
                            <?php if ($h['copias']): ?><div class="sv-ruta"><small>Hay copia en</small><b><?= esc($h['copias']) ?></b></div><?php endif; ?>
                            <?= $formular($h, true) ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($con): ?>
        <section class="sv-grupo" style="--n: <?= min(3, count($con)) ?>">
            <h2>Explicados <span><?= count($con) ?></span></h2>
            <p class="sv-nota">Estos números no se vuelven a usar.</p>
            <div class="sv-ids">
                <?php foreach ($con as $h): ?>
                    <div class="sv-panel sv-item" id="id-<?= esc($h['id'], 'attr') ?>">
                        <span class="sv-num quieto"><?= esc($h['id']) ?></span>
                        <span class="sv-que"><?= esc($h['motivo']) ?></span>
                        <?php if ($h['nombre']): ?><small><?= esc($sinId($h['nombre'], $h['id'])) ?></small><?php endif; ?>
                        <?php if ($h['baja_en'] || $h['copias']): ?>
                            <small><?= esc(implode(' · ', array_filter([$h['baja_en'] ? date('d/m/Y', strtotime($h['baja_en'])) : '', $h['copias'] ? 'Estaba en ' . $h['copias'] : '']))) ?></small>
                        <?php endif; ?>
                        <details><summary>Cambiar motivo</summary><?= $formular($h, false) ?></details>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    </div>

    <?php if (! $huecos): ?>
        <div class="sv-panel sv-vacio"><i class="bi bi-check2-circle"></i>No hay huecos: todos los números usados tienen su carpeta.</div>
    <?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-motivo]').forEach(b => b.addEventListener('click', () => {
    const i = b.closest('form').elements.motivo;
    i.value = b.dataset.motivo;
    i.focus();
}));
</script>
<?= $this->endSection() ?>
