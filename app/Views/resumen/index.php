<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
use App\Libraries\ResumenServicio;

$css   = static fn (string $f) => base_url('assets/css/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/css/' . $f) ?: 1);
$ahora = date('Y-n');
$marca = static fn (string $clave, string $texto, string $icono) => '<label class="rs-op"><input type="checkbox" data-rs="' . $clave . '"' . (in_array($clave, $ocultos, true) ? '' : ' checked') . '><i class="bi ' . $icono . '"></i><span>' . esc($texto) . '</span></label>';
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $css('ficha-variante.css') ?>">
<link rel="stylesheet" href="<?= $css('resumen.css') ?>">

<div class="fv rs">
    <div class="fv-top"><div class="fv-crumbs"><span>Resumen</span></div></div>
    <h1>Mira todo lo que has hecho</h1>
    <?php if (session('error')): ?><p class="rs-error" role="alert"><?= esc(session('error')) ?></p><?php endif; ?>

    <?php foreach ($anios as $anio => $meses): ?>
        <section class="fv-panel">
            <div class="fv-ph rs-ph"><h2><?= $anio ?></h2><a class="fv-btn<?= $anio === (int) date('Y') ? ' fv-btn-pri' : '' ?>" href="<?= site_url('resumen/' . $anio) ?>">Ver el año</a></div>
            <div class="rs-meses">
                <?php foreach (ResumenServicio::MESES as $m => $nombre): $n = $meses[$m] ?? 0; ?>
                    <?php if ($n): ?>
                        <a class="rs-mes" href="<?= site_url("resumen/$anio/$m") ?>"><b><?= ucfirst($nombre) ?></b><span><?= $n ?> <?= $n === 1 ? 'día' : 'días' ?><?= "$anio-$m" === $ahora ? ' · en curso' : '' ?></span><i style="width:<?= round($n / 31 * 100) ?>%"></i></a>
                    <?php else: ?>
                        <span class="rs-mes vacio"><b><?= ucfirst($nombre) ?></b></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if (! $anios): ?><p class="fv-vacio">Aún no hay nada apuntado con fecha.</p><?php endif; ?>

    <div class="rs-dos">
        <?php if ($bloqueadas): ?>
            <section class="fv-panel">
                <div class="fv-ph"><h3>Pantallas por desbloquear</h3><span class="cuenta">últimos 30 días</span></div>
                <?php foreach ($bloqueadas as $c): ?>
                    <div class="rs-candado"><b><?= esc($c['titulo']) ?></b><span class="n"><?= $c['n'] ?> de <?= $c['meta'] ?> <?= $c['unidad'] ?></span><span><?= esc($c['como']) ?></span><i><i style="width:<?= round($c['n'] / $c['meta'] * 100) ?>%"></i></i></div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <section class="fv-panel" id="rsAjustes">
            <div class="fv-ph"><h3>Qué quieres ver</h3></div>
            <?= $marca('avisos', 'Avisar en el inicio cuando haya un resumen nuevo', 'bi-bell') ?>
            <div class="rs-ops">
                <?php foreach (ResumenServicio::MODULOS as $k => [$nombre, $icono]): ?><?= $marca($k, $nombre, $icono) ?><?php endforeach; ?>
            </div>
            <p class="rs-nota">Apagar algo solo lo esconde del resumen en este navegador. Los datos se siguen guardando.</p>
        </section>
    </div>
</div>
<script>
document.getElementById('rsAjustes').addEventListener('change', function () {
    const off = [...this.querySelectorAll('[data-rs]:not(:checked)')].map(x => x.dataset.rs);
    document.cookie = 'tb_resumen_off=' + off.join(',') + '; path=/; max-age=31536000; samesite=lax';
});
</script>
<?= $this->endSection() ?>
