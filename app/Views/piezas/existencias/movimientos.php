<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('piezas/_nav') ?>
<?= $this->include('piezas/_fv_head') ?>
<link rel="stylesheet" href="<?= base_url('assets/css/piezas-movimientos.css') ?>?v=2">
<?php
    $idVar  = (int) $variante['id'];
    $nombre = trim(($familia['nombre'] ?? '') . ' ' . $variante['nombre']);
    $meses  = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $fecha  = static fn (?string $f): string => $f ? (int) date('j', strtotime($f)) . ' ' . $meses[(int) date('n', strtotime($f)) - 1] . (date('Y', strtotime($f)) === date('Y') ? '' : ' ' . date('Y', strtotime($f))) . ', ' . date('H:i', strtotime($f)) : '—';
    $signo  = static fn (int $n): string => ($n > 0 ? '+' : ($n < 0 ? '−' : '')) . abs($n);
    $num    = static fn (int $n): string => ($n < 0 ? '−' : '') . abs($n);
    $sitios = ['hueco' => $codigo ?? 'Sin hueco', 'ultimas' => 'Últimas', 'impresas' => 'Pendientes', 'pedido' => 'Pedido'];
    $enSitio = ['hueco' => 'en su hueco', 'ultimas' => 'en últimas', 'impresas' => 'en pendientes', 'pedido' => 'en pedido'];
    $deSitio = ['hueco' => 'su hueco', 'ultimas' => 'últimas impresas', 'impresas' => 'pendientes', 'pedido' => 'pedido'];
    $suma = static fn (string $tipo): int => array_sum(array_map(static fn (array $p): int => $p['tipo'] === $tipo ? abs($p['delta']) : 0, $pasos));
    $recuentos = array_filter($pasos, static fn (array $p): bool => $p['tipo'] === 'recuento');
    $ajuste = array_sum(array_column($recuentos, 'delta'));
    $tope = max([1, ...array_map(static fn (array $p): int => in_array($p['tipo'], ['entrada', 'salida'], true) ? abs($p['delta']) : 0, $pasos)]);
    $topeStock = max([1, ...array_column($pasos, 'total')]);
    $sumado = $pasos ? $pasos[0]['total'] : 0;
?>

<div class="fv pv">
    <div class="fv-top">
        <nav class="fv-crumbs"><a href="<?= site_url('piezas') ?>">Piezas</a><i class="bi bi-chevron-right"></i><a href="<?= site_url('piezas/existencias') ?>">Stock</a><i class="bi bi-chevron-right"></i><a href="<?= site_url('piezas/existencias/' . $idVar) ?>"><?= esc($nombre) ?></a><i class="bi bi-chevron-right"></i><span>Movimientos</span></nav>
        <div class="fv-acciones">
            <a href="<?= site_url('piezas/variante/' . $idVar) ?>" class="fv-gbtn"><i class="bi bi-box-arrow-up-right"></i> Ficha</a>
        </div>
    </div>

    <div class="fv-hero"><h1><?= esc($nombre) ?></h1></div>

    <section class="fv-panel">
        <div class="mv-cifras">
            <div><span class="k">En stock</span><span class="v"><?= (int) $stock ?></span></div>
            <div><span class="k">Entradas</span><span class="v"><?= $suma('entrada') ?></span></div>
            <div><span class="k">Salidas</span><span class="v"><?= $suma('salida') ?></span></div>
            <div><span class="k"><?= count($recuentos) === 1 ? '1 recuento' : count($recuentos) . ' recuentos' ?></span><span class="v<?= $ajuste ? ' e-bad' : '' ?>"><?= $signo($ajuste) ?></span></div>
        </div>
        <?php if ($sumado !== (int) $stock): ?>
            <p class="t3 mv-aviso">Los movimientos suman <?= $num($sumado) ?>; el stock descuenta las unidades a las que les falta alguna parte.</p>
        <?php endif; ?>
    </section>

    <section class="fv-panel mv">
        <?php if (!$pasos): ?>
            <p class="fv-vacio">Sin movimientos todavía.</p>
        <?php else: ?>
            <div class="mv-f mv-h"><span>Stock</span><div class="mv-m"><span>Salidas</span><span>Entradas</span></div><span>Dónde quedó</span></div>
            <?php foreach ($pasos as $p): ?>
                <?php
                    $q = abs($p['delta']);
                    $foto = $p['placa_id'] ? ($fotos['placa'][$p['placa_id']] ?? null) : ($p['salida_id'] ? ($fotos['salida'][$p['salida_id']] ?? null) : null);
                    $enlace = $p['placa_id'] ? site_url('piezas/placa/' . $p['placa_id'] . '/bitacora/editar') : ($p['salida_id'] ? site_url('piezas/salidas/' . $p['salida_id']) : null);
                    $titulo = $p['placa_id'] ? 'Placa #' . $p['placa_id'] : ($p['nota'] !== '' ? $p['nota'] : ($p['delta'] > 0 ? 'Alta a mano' : 'Baja a mano'));
                ?>
                <div class="mv-f <?= $p['tipo'] ?>">
                    <div class="mv-t"><b><?= $num($p['total']) ?></b><i style="--n:<?= round(max(0, $p['total']) / $topeStock, 4) ?>"></i></div>
                    <?php if ($p['tipo'] === 'traslado'): ?>
                        <div class="mv-tr"><?= isset($p['de']) ? $q . ' de ' . $deSitio[$p['de']] . ' a ' . $deSitio[$p['a']] : $signo($p['delta']) . ' ' . $enSitio[$p['sitio']] ?> <span class="t3"><?= $fecha($p['fecha']) ?><?= str_starts_with($p['nota'], 'Cuadre') ? ' · automático' : '' ?></span></div>
                    <?php elseif ($p['tipo'] === 'recuento'): ?>
                        <div class="mv-r">
                            <div class="mv-i izq"><b>Marcaba <?= $num($p['marcaba']) ?></b><small><?= $enSitio[$p['sitio']] ?></small></div>
                            <span class="mv-c"><?= $signo($p['delta']) ?></span>
                            <div class="mv-i"><b>Había <?= $num($p['habia']) ?></b><small>Recuento, <?= $fecha($p['fecha']) ?></small></div>
                        </div>
                    <?php else: ?>
                        <?php ob_start(); ?>
                            <div class="mv-i<?= $p['tipo'] === 'entrada' ? ' izq' : '' ?>">
                                <?php if ($foto): ?><a href="<?= esc($foto['vista'], 'attr') ?>" class="mv-foto" data-foto-grande title="Ver la foto en grande"><img src="<?= esc($foto['mini'], 'attr') ?>" alt="Foto de <?= esc($titulo, 'attr') ?>" loading="lazy" onerror="this.parentNode.remove()"></a><?php endif; ?>
                                <div>
                                    <b><?php if ($enlace): ?><a href="<?= $enlace ?>"><?= esc($titulo) ?></a><?php else: ?><?= esc($titulo) ?><?php endif; ?></b>
                                    <small><?= $fecha($p['fecha']) ?></small>
                                    <?php if ($p['editado']): ?><small class="e-warn" title="La cantidad o la línea se cambió después de darla de alta">Cambiada el <?= $fecha($p['editado']) ?></small><?php endif; ?>
                                </div>
                            </div>
                        <?php $info = ob_get_clean(); ?>
                        <?php $barra = '<div class="mv-b"><i style="--n:' . round($q / $tope, 4) . '"></i><span>' . $signo($p['delta']) . '</span></div>'; ?>
                        <div class="mv-m"><?= $p['tipo'] === 'entrada' ? $info . $barra : $barra . $info ?></div>
                    <?php endif; ?>
                    <div class="mv-d">
                        <?php $hay = array_filter($p['en']); ?>
                        <?php foreach ($hay as $s => $n): ?><div<?= $n < 0 ? ' class="e-bad"' : '' ?>><span><?= esc($sitios[$s]) ?></span><b><?= $num($n) ?></b></div><?php endforeach; ?>
                        <?php if (!$hay): ?><span>Nada</span><?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>
<?= $this->include('piezas/_foto_grande') ?>
<?= $this->endSection() ?>
