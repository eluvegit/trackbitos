<?php
/**
 * Botón de la columna "Para impresión": carga en la placa actual las
 * piezas de todos sus pedidos de golpe (Web::pedidosParaImpresionACarrito),
 * o solo las líneas a las que aún les faltan unidades por hacer.
 *
 * Por defecto es un botón cuadrado para la cabecera de la columna; con
 * $ancho = true sale a lo ancho con texto (móvil, donde la cabecera no se ve).
 *
 * @var array $pedidos los de la columna (con totalPiezas/piezasHechas de paraTarjetas)
 * @var bool  $ancho
 */
$ancho = $ancho ?? false;
$conFaltas = 0;
$unidadesFaltan = 0;
$unidadesTotal = 0;
foreach ($pedidos as $p) {
    $falta = max(0, (int) $p['totalPiezas'] - (int) $p['piezasHechas']);
    $conFaltas += $falta > 0 ? 1 : 0;
    $unidadesFaltan += $falta;
    $unidadesTotal += (int) $p['totalPiezas'];
}
$plural = static fn(int $n, string $uno, string $varios): string => $n . ' ' . ($n === 1 ? $uno : $varios);
?>
<?php if (!defined('PCI_ESTILOS')): define('PCI_ESTILOS', true); ?>
<style>
    .pci { position: relative; }
    .pci-btn { --c: var(--fv-accent, var(--bs-primary)); display: inline-grid; place-items: center; width: 28px; height: 28px; padding: 0; border: 1px solid color-mix(in srgb, var(--c) 45%, transparent); border-radius: 7px; background: color-mix(in srgb, var(--c) 14%, transparent); color: var(--c); font-size: 14px; line-height: 1; transition: background .12s, color .12s, border-color .12s, box-shadow .12s; }
    .pci-btn:hover, .pci-btn[aria-expanded="true"] { background: var(--c); border-color: var(--c); color: #fff; box-shadow: 0 0 0 3px color-mix(in srgb, var(--c) 22%, transparent); }
    .pci-btn.pci-ancho { display: flex; gap: 8px; width: 100%; height: 34px; font-size: 13px; font-weight: 500; place-content: center; }
    .pci-menu { --pci-borde: var(--fv-border-2, var(--bs-border-color)); width: 290px; max-width: calc(100vw - 24px); padding: 6px; border: 1px solid var(--pci-borde); border-radius: 12px; background: var(--fv-panel, var(--bs-body-bg)); box-shadow: 0 16px 40px rgb(0 0 0 / .45); font-family: var(--fv-f, inherit); }
    .pci-cab { display: flex; align-items: center; gap: 8px; padding: 6px 8px 8px; margin-bottom: 4px; border-bottom: 1px solid var(--fv-border, var(--bs-border-color)); font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--fv-text-3, var(--bs-tertiary-color)); }
    .pci-op { display: grid; grid-template-columns: 34px 1fr auto; align-items: center; gap: 10px; width: 100%; padding: 8px; border: 0; border-radius: 8px; background: none; color: var(--fv-text, var(--bs-emphasis-color)); text-align: left; transition: background .12s; }
    .pci-op:hover:not(:disabled), .pci-op:focus-visible { background: var(--fv-hover, var(--bs-tertiary-bg)); outline: 0; }
    .pci-op:disabled { opacity: .4; cursor: not-allowed; }
    .pci-ico { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 8px; font-size: 16px; }
    .pci-ico.todo { background: rgb(142 140 255 / .14); color: var(--fv-info, #8e8cff); }
    .pci-ico.faltan { background: rgb(245 165 36 / .14); color: var(--fv-warn, #f5a524); }
    .pci-txt { display: grid; gap: 1px; min-width: 0; }
    .pci-txt b { font-size: 13px; font-weight: 600; }
    .pci-txt small { font-size: 11.5px; color: var(--fv-text-2, var(--bs-secondary-color)); }
    .pci-n { font: 11px var(--fv-mono, monospace); color: var(--fv-text-2, var(--bs-secondary-color)); background: var(--fv-raised, var(--bs-secondary-bg)); border-radius: 5px; padding: 2px 7px; }
    .pci-pie { display: flex; gap: 6px; align-items: flex-start; padding: 8px 8px 4px; margin-top: 4px; border-top: 1px solid var(--fv-border, var(--bs-border-color)); font-size: 11.5px; color: var(--fv-text-3, var(--bs-tertiary-color)); }
</style>
<?php endif; ?>
<form method="post" action="<?= site_url('piezas/pedidos/cargar-placa') ?>" class="pci dropdown">
    <?= csrf_field() ?>
    <button type="button" class="pci-btn<?= $ancho ? ' pci-ancho' : '' ?>" data-bs-toggle="dropdown" aria-expanded="false"
            title="Cargar a la placa los pedidos de «Para impresión»" aria-label="Cargar a la placa">
        <i class="bi bi-printer"></i><?php if ($ancho): ?> Cargar a la placa<?php endif; ?>
    </button>
    <div class="dropdown-menu dropdown-menu-end pci-menu">
        <div class="pci-cab"><i class="bi bi-printer"></i> Cargar a la placa actual</div>
        <button type="submit" name="modo" value="todo" class="pci-op">
            <span class="pci-ico todo"><i class="bi bi-collection"></i></span>
            <span class="pci-txt">
                <b>Todos los pedidos</b>
                <small>Todas sus líneas, hechas o no · <?= $plural($unidadesTotal, 'unidad', 'unidades') ?></small>
            </span>
            <span class="pci-n"><?= count($pedidos) ?></span>
        </button>
        <button type="submit" name="modo" value="faltan" class="pci-op"<?= $conFaltas ? '' : ' disabled' ?>>
            <span class="pci-ico faltan"><i class="bi bi-hourglass-split"></i></span>
            <span class="pci-txt">
                <b>Solo lo que falta por hacer</b>
                <small><?= $conFaltas ? 'Líneas sin terminar · ' . $plural($unidadesFaltan, 'unidad pendiente', 'unidades pendientes') : 'No falta nada por hacer' ?></small>
            </span>
            <span class="pci-n"><?= $conFaltas ?></span>
        </button>
        <div class="pci-pie"><i class="bi bi-info-circle"></i> Se suma a lo que ya lleve la placa; no se repiten piezas.</div>
    </div>
</form>
