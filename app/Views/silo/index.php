<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Portada de Silo: el catálogo de carpetas. En PC, el menú del módulo queda
 * fijo a la izquierda y las carpetas ocupan el resto.
 */

// Todo lo que filtra y ordena viaja en la dirección: cada botón es un enlace
// que cambia una cosa y conserva las demás.
$desc = $filtros['dir'] === 'desc';
$ir   = static fn (array $cambios = []): string => esc(site_url('silo') . '?' . http_build_query(array_filter(array_merge([
    'q'            => $filtros['q'],
    'categoria_id' => $filtros['categoria_id'],
    'atributo_id'  => $filtros['atributo_id'],
    'anio'         => $filtros['anio'],
    'vista'        => $vista,
    'orden'        => $filtros['orden'],
    'dir'          => $filtros['dir'],
], $cambios), static fn ($v) => $v !== null && $v !== '')), 'attr');

$filtrando = ($filtros['q'] ?? '') !== '' || ! empty($filtros['categoria_id']) || ! empty($filtros['atributo_id']) || ! empty($filtros['anio']);
$cuantas   = count($piezas);
$ocupan    = array_sum(array_map('intval', array_column($piezas, 'tamano_bytes')));

// ruta => [texto, icono, avisos]; null separa grupos.
$menu = [
    'silo/galeria'      => ['Recuerdos', 'images', 0],
    'silo/unidades'     => ['Unidades', 'hdd-stack', 0],
    'silo/mi-pc'        => ['Mi PC', 'pc-display', 0],
    null,
    'silo/avisos'       => ['Avisos', 'bell', (int) $avisosProblema],
    'silo/tareas'       => ['Tareas', 'list-check', (int) $tareasPendientes],
    'silo/datos-faltan' => ['Datos que faltan', 'clipboard-x', 0],
    'silo/ids'          => ['ID sin carpeta', '123', 0],
    null,
    'silo/vocabulario'  => ['Vocabulario', 'tags', 0],
    'silo/ranking'      => ['Lo que más ocupa', 'bar-chart-line', 0],
    'silo/ayuda'        => ['Ayuda', 'question-circle', 0],
];
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas([]) ?>
        </div>
        <div class="sv-titular">
            <h1>Catálogo</h1>
            <a class="fv-btn fv-btn-pri sp-nueva" href="<?= site_url('silo/nueva') ?>"><i class="bi bi-plus-lg"></i>Nueva sesión</a>
        </div>
    </div>

    <?php foreach (['success' => 'ok', 'error' => 'err'] as $clave => $clase): ?>
        <?php if (session($clave)): ?><div class="fv-flash fv-flash-<?= $clase ?>" role="status"><?= esc(session($clave)) ?></div><?php endif; ?>
    <?php endforeach; ?>

    <div class="sy">
        <nav class="sy-indice" aria-label="Páginas de Silo">
            <?php foreach ($menu as $ruta => $m): ?>
                <?php if ($m === null): ?><hr><?php continue; endif; ?>
                <a href="<?= site_url($ruta) ?>"><i class="bi bi-<?= $m[1] ?>"></i><?= esc($m[0]) ?><?php if ($m[2]): ?><b><?= $m[2] ?></b><?php endif; ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="sy-cuerpo">
            <form method="get" action="<?= site_url('silo') ?>" class="sp-buscar" role="search">
                <?php foreach (['categoria_id' => $filtros['categoria_id'], 'atributo_id' => $filtros['atributo_id'], 'vista' => $vista, 'orden' => $filtros['orden'], 'dir' => $filtros['dir']] as $n => $v): ?>
                    <?php if ($v !== null && $v !== ''): ?><input type="hidden" name="<?= $n ?>" value="<?= esc($v, 'attr') ?>"><?php endif; ?>
                <?php endforeach; ?>
                <div class="sy-buscar">
                    <i class="bi bi-search"></i>
                    <input type="search" name="q" class="fv-input" aria-label="Buscar carpetas" placeholder="ID, nombre de carpeta o de fichero"
                           value="<?= esc($filtros['q'] ?? '', 'attr') ?>">
                </div>
                <select name="anio" class="fv-input" aria-label="Año" onchange="this.form.submit()">
                    <option value="">Todos los años</option>
                    <?php foreach ($anios as $a): ?>
                        <option value="<?= (int) $a ?>" <?= (string) $filtros['anio'] === (string) $a ? 'selected' : '' ?>><?= (int) $a ?></option>
                    <?php endforeach; ?>
                    <option value="sin_fecha" <?= $filtros['anio'] === 'sin_fecha' ? 'selected' : '' ?>>Sin fecha</option>
                </select>
                <button type="submit" class="fv-btn">Buscar</button>
            </form>

            <nav class="sv-chips" aria-label="Categoría">
                <?php if ($atributoFiltro): ?>
                    <a class="sv-chip puesto" href="<?= $ir(['atributo_id' => null]) ?>" title="Quitar este filtro"><?= esc($atributoFiltro['nombre']) ?><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
                <a class="sv-chip <?= empty($filtros['categoria_id']) ? 'puesto' : '' ?>" href="<?= $ir(['categoria_id' => null]) ?>" <?= empty($filtros['categoria_id']) ? 'aria-current="true"' : '' ?>>Todas</a>
                <?php foreach ($categorias as $c): ?>
                    <?php $puesta = (string) $filtros['categoria_id'] === (string) $c['id']; ?>
                    <a class="sv-chip <?= $puesta ? 'puesto' : '' ?>" href="<?= $ir(['categoria_id' => $c['id']]) ?>" <?= $puesta ? 'aria-current="true"' : '' ?>><?= esc(silo_titulo_categoria($c['nombre'])) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="sp-barra">
                <p><b><?= $cuantas ?></b> <?= $cuantas === 1 ? 'carpeta' : 'carpetas' ?><?php if ($ocupan): ?> · <?= esc(silo_formatear_tamano($ocupan)) ?><?php endif; ?>
                    <?php if ($filtrando): ?><a href="<?= $ir(['q' => null, 'categoria_id' => null, 'atributo_id' => null, 'anio' => null]) ?>">Quitar filtros</a><?php endif; ?></p>
                <div class="sp-seg" role="group" aria-label="Orden">
                    <?php // Pulsar el que ya está puesto le da la vuelta. ?>
                    <?php foreach (['nombre' => ['Por ID', 'últimos', 'primeros'], 'anio' => ['Por fecha', 'recientes', 'antiguas']] as $o => [$texto, $abajo, $arriba]): ?>
                        <?php $on = $filtros['orden'] === $o; ?>
                        <a href="<?= $ir(['orden' => $o, 'dir' => $on && $desc ? 'asc' : 'desc']) ?>" class="<?= $on ? 'on' : '' ?>" title="<?= $on ? 'Dar la vuelta al orden' : 'Lo más reciente primero' ?>">
                            <?= $texto ?><?php if ($on): ?><span>, <?= $desc ? $abajo : $arriba ?></span><i class="bi bi-arrow-<?= $desc ? 'down' : 'up' ?>"></i><?php endif; ?>
                        </a>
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
    </div>
</div>
<?= $this->endSection() ?>
