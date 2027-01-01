<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-listas.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Los ficheros que más ocupan. Las cuatro cifras de arriba son también el
 * filtro por tipo.
 *
 * @var array   $ficheros SiloFicheroModel::ranking()
 * @var array   $totales  SiloFicheroModel::totalesPorTipo()
 * @var ?string $tipo
 * @var int     $n
 */
$ir = static fn (?string $t, int $cuantos): string => esc(site_url('silo/ranking') . ($t !== null || $cuantos !== 100
    ? '?' . http_build_query(array_filter(['tipo' => $t, 'n' => $cuantos !== 100 ? $cuantos : null])) : ''), 'attr');
$todo   = (int) ($totales['total']['bytes'] ?? 0);
$maximo = (int) ($ficheros[0]['tamano_bytes'] ?? 0);
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top"><?= silo_migas(['Lo que más ocupa']) ?></div>
        <h1>Lo que más ocupa</h1>
    </div>

    <nav class="sl-cifras" aria-label="Tipo de fichero">
        <?php foreach (['' => ['Todo', 'hdd'], 'video' => ['Vídeos', 'camera-video'], 'foto' => ['Fotos', 'image'], 'otro' => ['Otros', 'file-earmark']] as $clave => [$texto, $icono]): ?>
            <?php $c = $totales[$clave ?: 'total'] ?? ['ficheros' => 0, 'bytes' => 0]; $on = (string) $tipo === $clave; ?>
            <a class="sv-panel <?= $on ? 'destaca' : '' ?> <?= ['video' => 'tc-videos', 'foto' => 'tc-fotos'][$clave] ?? '' ?>" href="<?= $ir($clave ?: null, $n) ?>" <?= $on ? 'aria-current="true"' : '' ?>>
                <span><i class="bi bi-<?= $icono ?>"></i><?= $texto ?></span>
                <b><?= esc(silo_formatear_tamano($c['bytes'] ?: null)) ?></b>
                <small><?= number_format($c['ficheros'], 0, ',', '.') ?> <?= $c['ficheros'] === 1 ? 'fichero' : 'ficheros' ?></small>
                <i class="sl-barra"><i style="width: <?= $todo ? round($c['bytes'] / $todo * 100, 1) : 0 ?>%"></i></i>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (! $ficheros): ?>
        <div class="sv-panel sv-vacio">No hay ficheros medidos. El tamaño lo apunta el escaneo del Maestro.</div>
    <?php else: ?>
        <ol class="sl-lista">
            <?php foreach ($ficheros as $i => $f): ?>
                <?php $bytes = (int) $f['tamano_bytes']; ?>
                <li>
                    <a class="sl-fichero" href="<?= site_url('silo/' . (int) $f['pieza_id']) ?>" title="<?= esc($f['nombre_carpeta'], 'attr') ?>">
                        <span class="sl-puesto"><?= $i + 1 ?></span>
                        <i class="bi <?= silo_icono_tipo($f['tipo']) ?> sl-ico <?= ['video' => 'tc-videos', 'foto' => 'tc-fotos'][$f['tipo']] ?? '' ?>"></i>
                        <span class="sp-txt">
                            <strong><?= esc($f['nombre']) ?></strong>
                            <span class="sp-meta"><b class="sl-id">#<?= esc($f['id_negocio']) ?></b> <?= esc(silo_descripcion_carpeta($f) ?: $f['nombre_carpeta']) ?></span>
                        </span>
                        <span class="sl-peso"><b><?= esc(silo_formatear_tamano($bytes ?: null)) ?></b><i class="sl-barra"><i style="width: <?= $maximo ? round($bytes / $maximo * 100, 1) : 0 ?>%"></i></i></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if (count($ficheros) >= $n && $n < 500): ?>
            <p class="sl-mas"><a class="fv-btn" href="<?= $ir($tipo, min($n * 2, 500)) ?>">Ver <?= min($n * 2, 500) ?></a></p>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
