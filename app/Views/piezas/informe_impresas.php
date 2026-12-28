<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<?php
/**
 * Informe de lo impreso en un día: piezas-informe.js lo dibuja en una o
 * varias imágenes, que son a la vez la vista previa y lo que se comparte.
 */
$ver  = static fn (string $f): int => (int) @filemtime(FCPATH . $f);
$suma = static fn (array $g): int => array_sum(array_column($g, 'n'));
$hay  = $datos['nuevas'] !== [] || $datos['extra'] !== [];
?>
<link rel="stylesheet" href="<?= base_url('assets/css/piezas-informe.css') ?>?v=<?= $ver('assets/css/piezas-informe.css') ?>">

<div class="fv pv inf" id="informe">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><span>Informe de impresas</span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/ubicaciones/ultimas') ?>" class="fv-gbtn"><i class="bi bi-box-arrow-in-down"></i> Últimas impresas</a>
            <a href="<?= site_url('piezas/placas') ?>" class="fv-gbtn"><i class="bi bi-printer"></i> Placas</a>
        </div>
    </div>

    <div class="fv-hero">
        <h1>Informe de impresas</h1>
        <?php if ($dia !== ''): ?>
            <div class="fv-meta">
                <span><?= count($datos['nuevas']) ?> <?= count($datos['nuevas']) === 1 ? 'nueva' : 'nuevas' ?> (<?= $suma($datos['nuevas']) ?> uds)</span><span class="fv-dot"></span>
                <span><?= count($datos['extra']) ?> de material extra (<?= $suma($datos['extra']) ?> uds)</span>
                <?php if ($datos['fallidas'] > 0): ?>
                    <span class="fv-dot"></span><span><?= $datos['fallidas'] ?> <?= $datos['fallidas'] === 1 ? 'salió mal y no va' : 'salieron mal y no van' ?> en el informe</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($dia === ''): ?>
        <p class="t2">Todavía no hay ninguna placa marcada como impresa.</p>
    <?php else: ?>
        <div class="inf-controles">
            <form method="get" action="<?= site_url('piezas/informe-impresas') ?>">
                <label for="infDia">Día</label>
                <select name="dia" id="infDia" onchange="this.form.submit()">
                    <?php foreach ($dias as $d => $n): ?>
                        <option value="<?= esc($d, 'attr') ?>"<?= $d === $dia ? ' selected' : '' ?>><?= esc($nombres[$d]) ?> · <?= $n ?> <?= $n === 1 ? 'placa' : 'placas' ?><?= $d === array_key_first($dias) ? ' (lo último)' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if ($hay): ?>
                <?php if ($datos['nuevas'] !== [] && $datos['extra'] !== []): ?>
                    <label class="inf-check"><input type="checkbox" data-inf-extra checked> Incluir material extra</label>
                <?php endif; ?>
                <div class="inf-botones">
                    <button type="button" class="fv-btn fv-btn-pri" data-inf-compartir hidden disabled><i class="bi bi-share"></i> Compartir</button>
                    <button type="button" class="fv-btn" data-inf-descargar disabled><i class="bi bi-download"></i> Descargar</button>
                    <button type="button" class="fv-btn" data-inf-pdf disabled><i class="bi bi-file-earmark-pdf"></i> PDF / imprimir</button>
                    <button type="button" class="fv-btn" data-inf-texto><i class="bi bi-clipboard"></i> Copiar texto</button>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($hay): ?>
            <p class="t2" data-inf-aviso role="status">Preparando el informe…</p>
            <div class="inf-paginas" data-inf-paginas></div>
            <script>
            window.INFORME = <?= json_encode([
                'dia'    => $dia,
                'fecha'  => $nombres[$dia],
                'nuevas' => $datos['nuevas'],
                'extra'  => $datos['extra'],
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
            </script>
            <script src="<?= base_url('assets/js/piezas-informe.js') ?>?v=<?= $ver('assets/js/piezas-informe.js') ?>"></script>
        <?php else: ?>
            <p class="t2">Ese día no salió bien ninguna pieza.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
