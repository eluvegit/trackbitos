<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-unidades.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Mi PC: para reconocer cada disco que tienes en la mano y entrar en él.
 *
 * @var array $porNivel  @var array $bucketsPorUnidad
 */
$niveles = [1 => 'Maestro', 2 => 'Copia por año', 3 => 'Copia por temática'];
$hay     = array_filter($porNivel);
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas(['Mi PC']) ?>
            <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('silo/unidades') ?>"><i class="bi bi-hdd-stack"></i>Unidades</a></div>
        </div>
        <h1>Mi PC</h1>
    </div>

    <?php if (! $hay): ?>
        <div class="sv-panel sv-vacio">Todavía no hay discos dados de alta. <a class="su-enlace" href="<?= site_url('silo/unidades') ?>">Añadir el primero</a></div>
    <?php endif; ?>

    <?php foreach ($niveles as $nivel => $titulo): ?>
        <?php if (empty($porNivel[$nivel])) { continue; } ?>
        <section class="su-nivel">
            <header><h2><?= $titulo ?> <span><?= count($porNivel[$nivel]) ?></span></h2></header>
            <div class="su-rejilla">
                <?php foreach ($porNivel[$nivel] as $u): ?>
                    <?php $guarda = $nivel !== 1 ? (($bucketsPorUnidad[$u['id']] ?? '') ?: (string) ($u['agrupador'] ?? '')) : ''; ?>
                    <a class="sv-panel su-unidad su-pc" href="<?= site_url('silo/unidades/' . $u['id']) ?>">
                        <span class="su-dibujo"><?= silo_icono_unidad($u['tipo_fisico'] ?? null) ?></span>
                        <div>
                            <strong><?= esc(silo_unidad_nombre($u)) ?></strong>
                            <small><?= $u['capacidad_bytes'] ? esc(silo_tamano_corto((int) $u['capacidad_bytes'])) : 'Sin medir' ?></small>
                            <?php if ($u['espejo_de'] !== null || $guarda !== ''): ?><p class="su-guarda"><?= esc($u['espejo_de'] !== null ? 'Espejo del Maestro' : str_replace('sin_fecha', 'sin fecha', $guarda)) ?></p><?php endif; ?>
                            <p class="su-senas <?= empty($u['identificacion_fisica']) ? 'e-warn' : '' ?>"><?= empty($u['identificacion_fisica']) ? 'Sin señas para reconocerlo. Ponlas en Unidades.' : esc($u['identificacion_fisica']) ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>
