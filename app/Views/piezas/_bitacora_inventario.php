<?php
/**
 * Panel de inventario + "dónde colocar esto" de la bitácora de una placa.
 * Vista propia (antes vivía embebida en _bitacora_form.php) para poder
 * repintarla entera por AJAX tras dar de alta/quitar del inventario o fijar
 * un hueco, sin recargar la página — recargar aquí desplazaba la pantalla al
 * principio en cada acción, un coñazo con lo larga que es la bitácora.
 *
 * data-url-huecos-base: base para el enlace del badge de cada hueco, que el
 * JS construye a mano tras fijar/asignar sin tener que repintar la fila
 * entera desde el servidor.
 */
$idPlaca = (int) $placa['id'];
$colocacion = $colocacion ?? [];
$colocacionHuecos = $colocacionHuecos ?? [];
?>
<div data-panel-inventario data-placa="<?= $idPlaca ?>"
    data-url-huecos-base="<?= site_url('piezas/ubicaciones/huecos') ?>">

    <?php // Alta en existencias (fase 60): da de alta / recuadra en el
          // inventario lo servible de cada línea (copias − fallidas).
          // Re-pulsable: si luego cambian copias o fallidas y se vuelve a
          // pulsar, se reajusta lo ya dado de alta, no se añade otro
          // movimiento. Formulario propio, fuera del <form> de la
          // bitácora — mismo patrón que la subida de fotos. ?>
    <div class="mt-3 pt-2 border-top d-flex flex-wrap align-items-center gap-2">
        <?php if ($placa['inventario_en_recuento']): ?>
            <span class="text-muted small">
                <i class="bi bi-clipboard-check text-success"></i>
                Contada en el recuento a mano (marcada el <?= esc(substr((string) $placa['inventario_en_recuento'], 0, 16)) ?>): no se da de alta.
            </span>
            <form method="post" action="<?= site_url('piezas/placa/' . $idPlaca . '/inventario/recuento') ?>"
                data-ajax-form="inventario-recuento"
                data-confirmar="¿Desmarcar del recuento? Podrás darla de alta en el inventario.">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Desmarcar</button>
            </form>
        <?php else: ?>
        <form method="post" action="<?= site_url('piezas/placa/' . $idPlaca . '/inventario') ?>"
            data-ajax-form="inventario-sincronizar" class="d-flex gap-1 align-items-center">
            <?= csrf_field() ?>
            <?php // Ya dada de alta: por defecto, la caja en la que entró (si
                  // no, una línea nueva se iría a otra caja aunque la placa
                  // hubiera entrado en la de pedido). ?>
            <?php $cajaActual = $placa['inventario_sincronizado_en'] ? (new \App\Services\PiezaInventario())->cajaDePlaca($idPlaca) : 'ultimas'; ?>
            <select name="caja" class="form-select form-select-sm" style="width: auto;" title="A qué caja van las piezas nuevas">
                <?php foreach (\App\Services\PiezaInventario::CAJAS as $cajaClave => $cajaNombre): ?>
                    <option value="<?= $cajaClave ?>"<?= $cajaActual === $cajaClave ? ' selected' : '' ?>>a <?= esc(mb_strtolower($cajaNombre)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-success">
                <i class="bi bi-boxes"></i>
                <?= $placa['inventario_sincronizado_en'] ? 'Actualizar inventario con esta placa' : 'Dar de alta en inventario' ?>
            </button>
        </form>
        <?php if ($placa['inventario_sincronizado_en']): ?>
            <span class="text-muted small">
                <i class="bi bi-check2-circle text-success"></i>
                Sincronizado el <?= esc(substr((string) $placa['inventario_sincronizado_en'], 0, 16)) ?>
            </span>
            <form method="post" action="<?= site_url('piezas/placa/' . $idPlaca . '/inventario/quitar') ?>"
                data-ajax-form="inventario-quitar"
                data-confirmar="¿Quitar del inventario todo lo que aportaba esta placa?">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-x-lg"></i> Quitar del inventario
                </button>
            </form>
        <?php else: ?>
            <form method="post" action="<?= site_url('piezas/placa/' . $idPlaca . '/inventario/recuento') ?>"
                data-ajax-form="inventario-recuento"
                data-confirmar="¿Marcar como ya contada en el recuento? No se sumará al stock.">
                <?= csrf_field() ?>
                <button class="btn btn-sm btn-outline-secondary" title="Sus piezas ya entraron con un alta a mano">
                    <i class="bi bi-clipboard-check"></i> Ya contada en el recuento
                </button>
            </form>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($placa['inventario_sincronizado_en'] && $cajaActual === 'ultimas'): ?>
            <a href="<?= site_url('piezas/ubicaciones/ultimas?placa=' . $idPlaca) ?>" class="btn btn-sm btn-primary">
                <i class="bi bi-box-arrow-in-down"></i> Repartir estas piezas
            </a>
        <?php endif; ?>
        <a href="<?= site_url('piezas/ubicaciones/cajas') ?>" class="btn btn-sm btn-outline-secondary" title="Lo impreso pendiente de guardar">
            <i class="bi bi-box-seam"></i> Pendientes y de pedido
        </a>
        <a href="<?= site_url('piezas/existencias') ?>" class="btn btn-sm btn-outline-secondary" title="Ver stock">
            <i class="bi bi-box-arrow-up-right"></i> Stock
        </a>
    </div>

    <?php // Chuleta para ir a colocarlo físicamente (una vez sincronizado):
          // a qué hueco va cada pieza servible: el suyo, o a elegir si
          // todavía no tiene.
          // Ver Web::colocacionDePlaca(). ?>
    <?php if ($placa['inventario_sincronizado_en'] && !empty($colocacion)): ?>
        <div class="mt-3 pt-2 border-top">
            <div class="small fw-semibold text-body-secondary mb-2"><i class="bi bi-signpost-2"></i> Dónde colocar esto</div>
            <div class="d-flex flex-column gap-2">
                <?php foreach ($colocacion as $c): ?>
                    <div class="d-flex align-items-center gap-2 flex-wrap" data-fila-colocacion data-variante-id="<?= (int) $c['varianteId'] ?>">
                        <?php if ($c['miniatura']): ?>
                            <img src="<?= esc($c['miniatura'], 'attr') ?>" alt="" loading="lazy"
                                style="width: 1.8rem; height: 1.8rem; object-fit: cover; border-radius: .35rem;">
                        <?php endif; ?>
                        <span class="flex-grow-1 small">
                            <?= esc($c['nombre']) ?> <span class="text-muted">· <?= (int) $c['servible'] ?> uds.</span>
                        </span>

                        <span class="d-flex align-items-center gap-1" data-colocacion-controles>
                            <?php if ($c['codigo']): ?>
                                <a href="<?= site_url('piezas/ubicaciones/huecos/' . (int) $c['huecoId']) ?>"
                                    class="badge rounded-pill text-decoration-none text-bg-primary" title="Hueco de esta pieza">
                                    <i class="bi bi-geo-alt"></i> <?= esc($c['codigo']) ?>
                                </a>
                            <?php elseif (empty($colocacionHuecos)): ?>
                                <span class="text-muted small">
                                    Sin estuches todavía —
                                    <a href="<?= site_url('piezas/ubicaciones') ?>" target="_blank">crea un estuche y huecos</a>.
                                </span>
                            <?php else: ?>
                                <form method="post" action="<?= site_url('piezas/existencias/' . $c['varianteId'] . '/hueco-defecto') ?>"
                                    data-ajax-form="hueco-defecto" class="d-flex gap-1 align-items-center">
                                    <?= csrf_field() ?>
                                    <select name="hueco_id" required class="form-select form-select-sm" style="max-width: 14rem;" data-hueco data-hueco-enviar data-hueco-para="<?= esc($c['nombre'], 'attr') ?>">
                                        <option value="">¿Dónde va?</option>
                                        <?php $estucheActual = null; ?>
                                        <?php foreach ($colocacionHuecos as $hd): ?>
                                            <?php if ($estucheActual !== (int) $hd['estuche']['id']): ?>
                                                <?php if ($estucheActual !== null): ?></optgroup><?php endif; ?>
                                                <optgroup label="<?= esc($hd['estuche']['codigo']) ?>">
                                                <?php $estucheActual = (int) $hd['estuche']['id']; ?>
                                            <?php endif; ?>
                                            <option value="<?= (int) $hd['hueco']['id'] ?>"><?= esc($hd['codigo']) ?><?= $hd['libre'] ? ' (libre)' : '' ?></option>
                                        <?php endforeach; ?>
                                        <?php if ($estucheActual !== null): ?></optgroup><?php endif; ?>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-primary">Asignar</button>
                                </form>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="text-muted mt-2 mb-0" style="font-size: .72rem;">
                El hueco que elijas aquí pasa a ser el de esa pieza: lo impreso entra en la caja y,
                al repartirlo en Últimas impresas, va a ese hueco.
            </p>
        </div>
    <?php endif; ?>
</div>
