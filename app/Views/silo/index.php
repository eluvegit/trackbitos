<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>

<?= $this->include('silo/_estilos_control') ?>
<?= $this->include('silo/_estilos_nivel') ?>

<div class="silo-control-breadcrumb">
    <span class="silo-control-dot"></span>
    <a href="<?= site_url('dashboard') ?>">Dashboard</a> / Silo
    <span class="silo-control-iconos">
        <a href="<?= site_url('silo/galeria') ?>" title="Galería: fotos y vídeos"><i class="bi bi-images"></i></a>
        <a href="<?= site_url('silo/vocabulario') ?>" title="Vocabulario"><i class="bi bi-tags"></i></a>
        <a href="<?= site_url('silo/unidades') ?>" title="Unidades"><i class="bi bi-hdd-stack"></i></a>
        <a href="<?= site_url('silo/mi-pc') ?>" title="Mi PC"><i class="bi bi-pc-display"></i></a>
        <a href="<?= site_url('silo/ranking') ?>" title="Lo que más ocupa"><i class="bi bi-bar-chart-line"></i></a>
        <a href="<?= site_url('silo/datos-faltan') ?>" title="Datos que faltan"><i class="bi bi-clipboard-x"></i></a>
        <a href="<?= site_url('silo/avisos') ?>" title="Avisos de los escaneos" class="position-relative">
            <i class="bi bi-bell"></i>
            <?php if (!empty($avisosProblema)): ?>
                <span class="badge rounded-pill text-bg-danger position-absolute top-0 start-100 translate-middle" style="font-size: .55rem;"><?= (int) $avisosProblema ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= site_url('silo/tareas') ?>" title="Tareas pendientes" class="position-relative">
            <i class="bi bi-list-check"></i>
            <?php if (!empty($tareasPendientes)): ?>
                <span class="badge rounded-pill text-bg-warning position-absolute top-0 start-100 translate-middle" style="font-size: .55rem;"><?= (int) $tareasPendientes ?></span>
            <?php endif; ?>
        </a>
        <a href="<?= site_url('silo/ayuda') ?>" title="Ayuda"><i class="bi bi-question-circle"></i></a>
        <a href="<?= site_url('silo/nueva') ?>" class="text-success" title="Preparar una sesión nueva"><i class="bi bi-plus-circle"></i></a>
    </span>
</div>
<h1 class="silo-control-titulo">Catálogo de <strong>Piezas</strong></h1>

<?php if (session('success')): ?>
    <div class="alert alert-success py-2"><?= esc(session('success')) ?></div>
<?php endif; ?>

<?php if (!empty($atributoFiltro)): ?>
    <div class="alert alert-info py-2 d-flex align-items-center gap-2">
        <i class="bi bi-funnel"></i>
        Filtrando por <strong><?= esc($atributoFiltro['nombre']) ?></strong>
        <a href="<?= site_url('silo') ?>" class="ms-auto btn btn-sm btn-outline-secondary">
            Quitar filtro <i class="bi bi-x-lg"></i>
        </a>
    </div>
<?php endif; ?>

<?php $vista = $vista ?? 'lista2'; ?>

<form method="get" action="<?= site_url('silo') ?>" class="row g-2 mb-3">
    <?php if (!empty($filtros['atributo_id'])): ?>
        <input type="hidden" name="atributo_id" value="<?= (int) $filtros['atributo_id'] ?>">
    <?php endif; ?>
    <input type="hidden" name="vista" value="<?= esc($vista, 'attr') ?>">
    <input type="hidden" name="orden" value="<?= esc($filtros['orden'] ?? 'nombre', 'attr') ?>">
    <input type="hidden" name="dir" value="<?= esc($filtros['dir'] ?? 'desc', 'attr') ?>">
    <div class="col-sm-6 col-md-4">
        <input type="text" name="q" class="form-control" placeholder="Buscar por ID, nombre de carpeta o de fichero..."
               value="<?= esc($filtros['q'] ?? '') ?>">
    </div>
    <div class="col-sm-6 col-md-3">
        <select name="categoria_id" class="form-select">
            <option value="">Todas las categorías</option>
            <?php foreach ($categorias as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (string) ($filtros['categoria_id'] ?? '') === (string) $c['id'] ? 'selected' : '' ?>>
                    <?= esc(silo_titulo_categoria($c['nombre'])) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-sm-6 col-md-2">
        <select name="anio" class="form-select">
            <option value="">Todos los años</option>
            <?php foreach ($anios as $a): ?>
                <option value="<?= (int) $a ?>" <?= (string) ($filtros['anio'] ?? '') === (string) $a ? 'selected' : '' ?>>
                    <?= (int) $a ?>
                </option>
            <?php endforeach; ?>
            <option value="sin_fecha" <?= ($filtros['anio'] ?? '') === 'sin_fecha' ? 'selected' : '' ?>>Sin fecha</option>
        </select>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-outline-secondary">Buscar</button>
    </div>
</form>

<?php
$qsBase = static fn (array $overrides = []) => site_url('silo') . '?' . http_build_query(array_merge(
    array_filter([
        'q'            => $filtros['q'] ?? null,
        'categoria_id' => $filtros['categoria_id'] ?? null,
        'atributo_id'  => $filtros['atributo_id'] ?? null,
        'anio'         => $filtros['anio'] ?? null,
    ]),
    ['vista' => $vista, 'orden' => $filtros['orden'] ?? 'nombre', 'dir' => $filtros['dir'] ?? 'desc'],
    $overrides
));
$vistaQs = static fn ($v) => $qsBase(['vista' => $v]);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <div class="btn-group btn-group-sm" role="group" aria-label="Orden">
        <?php // Pulsar el que ya está activo le da la vuelta. ?>
        <?php foreach (['nombre' => 'ID', 'anio' => 'Año'] as $o => $texto): ?>
            <?php
            $activo = ($filtros['orden'] ?? 'nombre') === $o;
            $desc   = ($filtros['dir'] ?? 'desc') === 'desc';
            ?>
            <a href="<?= esc($qsBase(['orden' => $o, 'dir' => $activo && $desc ? 'asc' : 'desc']), 'attr') ?>"
               class="btn btn-outline-secondary <?= $activo ? 'active' : '' ?>"
               title="<?= $activo ? 'Dar la vuelta al orden' : 'Ordenar por ' . $texto . ', lo más reciente primero' ?>">
                <?= $texto ?><?php if ($activo): ?> <i class="bi <?= $desc ? 'bi-arrow-down' : 'bi-arrow-up' ?>"></i> <?= $desc ? 'recientes' : 'antiguos' ?><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
    <div class="btn-group btn-group-sm" role="group" aria-label="Forma de ver las carpetas">
        <a href="<?= esc($vistaQs('lista2'), 'attr') ?>"
           class="btn btn-outline-secondary <?= $vista === 'lista2' ? 'active' : '' ?>" title="Listado">
            <i class="bi bi-card-text"></i>
        </a>
        <a href="<?= esc($vistaQs('galeria2'), 'attr') ?>"
           class="btn btn-outline-secondary <?= $vista === 'galeria2' ? 'active' : '' ?>" title="Galería de carpetas">
            <i class="bi bi-grid-1x2"></i>
        </a>
        <a href="<?= esc($vistaQs('miniaturas'), 'attr') ?>"
           class="btn btn-outline-secondary <?= $vista === 'miniaturas' ? 'active' : '' ?>" title="Portadas con miniaturas">
            <i class="bi bi-images"></i>
        </a>
    </div>
</div>

<?= $this->include(match ($vista) {
    'galeria'    => 'silo/_galeria_piezas',
    'lista2'     => 'silo/_listado_piezas_v2',
    'galeria2'   => 'silo/_galeria_piezas_v2',
    'miniaturas' => 'silo/_miniaturas_piezas',
    default      => 'silo/_listado_piezas',
}) ?>

<?= $this->endSection() ?>
