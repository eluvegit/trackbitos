<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-unidades.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Lo que hay en una unidad, como si abrieras el disco.
 *
 * @var array  $unidad  @var array $piezas  @var array $proxiesPorPieza
 * @var string $vista   lista2, galeria2 o miniaturas
 * @var string $orden   nombre o fecha
 * @var string $guarda  años o categorías que le tocan
 * @var array  $estado  silo_unidad_estado()
 */
$ir     = static fn (array $q): string => esc(site_url('silo/unidades/' . $unidad['id']) . '?' . http_build_query($q + ['vista' => $vista, 'orden' => $orden]), 'attr');
$nombre = silo_unidad_nombre($unidad);
$usado  = array_sum(array_map('intval', array_column($piezas, 'tamano_bytes')));
$cap    = $unidad['capacidad_bytes'] !== null ? (int) $unidad['capacidad_bytes'] : null;
$que    = $unidad['espejo_de'] !== null ? 'Espejo del Maestro' : [1 => 'Maestro', 2 => 'Copia por año', 3 => 'Copia por temática'][(int) $unidad['nivel']];
$cuantas = count($piezas);
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas(['silo/unidades' => 'Unidades', $nombre]) ?>
            <div class="fv-acciones">
                <a class="fv-gbtn" href="<?= site_url('silo/mi-pc') ?>"><i class="bi bi-pc-display"></i>Mi PC</a>
                <a class="fv-gbtn" href="<?= site_url('silo/unidades') ?>#editar-<?= (int) $unidad['id'] ?>"><i class="bi bi-pencil"></i>Editar</a>
            </div>
        </div>
        <h1><?= esc($nombre) ?></h1>
    </div>

    <div class="sv-ficha su-ficha">
        <span class="su-dibujo"><?= silo_icono_unidad($unidad['tipo_fisico'] ?? null) ?></span>
        <div>
            <b><?= $que ?></b> <span class="fv-estado <?= $estado[1] ?>" title="<?= esc($estado[2], 'attr') ?>"><?= esc($estado[0]) ?></span>
            <?php if ($guarda !== ''): ?><p class="su-guarda"><?= esc(str_replace('sin_fecha', 'sin fecha', $guarda)) ?></p><?php endif; ?>
            <?php if (! empty($unidad['identificacion_fisica'])): ?><p class="su-senas"><?= esc($unidad['identificacion_fisica']) ?></p><?php endif; ?>
        </div>
        <?= view('silo/_uso', ['usado' => $unidad['espejo_de'] !== null ? null : $usado, 'cap' => $cap, 'excede' => $cap !== null && $usado > $cap], ['saveData' => false]) ?>
    </div>

    <?php if (! $piezas): ?>
        <div class="sv-panel sv-vacio"><?= $unidad['espejo_de'] !== null ? 'Es una copia exacta del Maestro: sus carpetas se ven allí.' : 'Aquí no hay ninguna carpeta todavía.' ?></div>
    <?php else: ?>
        <div>
            <div class="sp-barra">
                <p><b><?= $cuantas ?></b> <?= $cuantas === 1 ? 'carpeta' : 'carpetas' ?></p>
                <div class="sp-seg" role="group" aria-label="Orden">
                    <?php foreach (['nombre' => 'Por ID', 'fecha' => 'Por fecha'] as $o => $texto): ?>
                        <a href="<?= $ir(['orden' => $o]) ?>" class="<?= $orden === $o ? 'on' : '' ?>" <?= $orden === $o ? 'aria-current="true"' : '' ?>><?= $texto ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="sp-seg" role="group" aria-label="Forma de ver las carpetas">
                    <?php foreach (['lista2' => ['Lista', 'list-ul'], 'galeria2' => ['Fichas', 'grid'], 'miniaturas' => ['Mosaico', 'images']] as $v => [$texto, $ico]): ?>
                        <a href="<?= $ir(['vista' => $v]) ?>" class="<?= $vista === $v ? 'on' : '' ?>" title="<?= $texto ?>" aria-label="<?= $texto ?>" <?= $vista === $v ? 'aria-current="true"' : '' ?>><i class="bi bi-<?= $ico ?>"></i></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?= $this->include('silo/_carpetas') ?>
        </div>
    <?php endif; ?>
</div>
<?= $this->endSection() ?>
