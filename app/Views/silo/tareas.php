<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'silo-portada.css', 'silo-listas.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Cola de tareas de Silo: escaneos pedidos desde la web y copias que hay que
 * renombrar o mover en un USB.
 *
 * @var array $tareas      SiloTareaModel::paraListado()
 * @var array $piezas      por id
 * @var array $unidades    unidades de destino, por id
 * @var bool  $verCerradas
 * @var int   $pendientes
 */
$tipoInfo = [
    'renombrar_copia' => ['Renombrar la copia', 'pencil'],
    'mover_copia'     => ['Mover la copia', 'arrow-left-right'],
    'escaneo_maestro' => ['Escanear', 'arrow-repeat'],
];
$estadoInfo = [
    'pendiente' => ['Pendiente', 'e-warn'],
    'en_curso'  => ['En curso', 'e-info'],
    'hecha'     => ['Hecha', 'e-ok'],
    'error'     => ['Error', 'e-bad'],
    'cancelada' => ['Cancelada', 'e-neu'],
];
$copiaTexto = [1 => 'Maestro', 2 => 'Copia por año', 3 => 'Copia por temática'];
$hayCopias  = array_intersect(array_column($tareas, 'tipo'), ['renombrar_copia', 'mover_copia']) !== [];
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas(['Tareas']) ?>
            <div class="fv-acciones">
                <a class="fv-gbtn" href="<?= site_url('silo/avisos') ?>"><i class="bi bi-bell"></i>Avisos</a>
                <a class="fv-gbtn" href="<?= site_url('silo/ayuda') ?>#como-reclasificar"><i class="bi bi-question-circle"></i>Ayuda</a>
            </div>
        </div>
        <h1>Tareas</h1>
    </div>

    <?php foreach (['success' => 'ok', 'error' => 'err'] as $clave => $clase): ?>
        <?php if (session($clave)): ?><div class="fv-flash fv-flash-<?= $clase ?>" role="status"><?= esc(session($clave)) ?></div><?php endif; ?>
    <?php endforeach; ?>

    <div>
        <nav class="sv-chips antes" aria-label="Qué tareas ver">
            <a class="sv-chip <?= $verCerradas ? '' : 'puesto' ?>" href="<?= site_url('silo/tareas') ?>" <?= $verCerradas ? '' : 'aria-current="true"' ?>>Pendientes <b><?= (int) $pendientes ?></b></a>
            <a class="sv-chip <?= $verCerradas ? 'puesto' : '' ?>" href="<?= site_url('silo/tareas?ver=cerradas') ?>" <?= $verCerradas ? 'aria-current="true"' : '' ?>>Cerradas</a>
        </nav>

        <?php if (! $verCerradas && $hayCopias): ?>
            <p class="sl-explica">Una carpeta cambió de nombre en el Maestro y su copia en el USB sigue como antes. <code>silo --copiar</code> lo arregla y cierra la tarea. Si lo haces tú a mano en el USB, pulsa «Hecho».</p>
        <?php endif; ?>

        <?php if (! $tareas): ?>
            <div class="sv-panel sv-vacio"><?php if ($verCerradas): ?>Todavía no hay tareas cerradas.<?php else: ?><i class="bi bi-check2-circle"></i>Nada pendiente.<?php endif; ?></div>
        <?php else: ?>
            <ul class="sl-lista">
                <?php foreach ($tareas as $t): ?>
                    <?php
                    [$texto, $icono] = $tipoInfo[$t['tipo']] ?? [$t['tipo'], 'gear'];
                    [$estado, $color] = $estadoInfo[$t['estado']] ?? [$t['estado'], 'e-neu'];
                    $d       = $t['datos'];
                    $pieza   = $piezas[(int) ($d['pieza_id'] ?? 0)] ?? null;
                    $destino = $unidades[(int) ($d['unidad_destino_id'] ?? 0)] ?? null;
                    $esCopia = in_array($t['tipo'], ['renombrar_copia', 'mover_copia'], true);
                    $unidad  = $t['nivel'] !== null ? silo_unidad_nombre(['etiqueta' => $t['unidad_etiqueta'], 'nivel' => $t['nivel'], 'numero' => $t['numero']]) : '';
                    ?>
                    <li class="sl-tarea">
                        <i class="bi bi-<?= $icono ?> sl-ico"></i>
                        <div class="sp-txt">
                            <strong><?= esc($texto) ?><?php if ($unidad !== ''): ?> <a class="sl-disco" href="<?= site_url('silo/unidades/' . $t['unidad_id']) ?>"><?= esc($unidad) ?></a><?php endif; ?></strong>
                            <span class="sp-meta"><?php if ($pieza): ?><a class="sl-id" href="<?= site_url('silo/' . $pieza['id']) ?>">#<?= esc($pieza['id_negocio']) ?></a> · <?php endif; ?><?php if ($esCopia && isset($copiaTexto[(int) ($d['copia'] ?? 0)])): ?><?= $copiaTexto[(int) $d['copia']] ?> · <?php endif; ?><?= esc(date('d/m/Y, H:i', strtotime((string) $t['creado_en']))) ?></span>
                            <?php if ($esCopia): ?>
                                <dl class="sl-cambio"><dt>De</dt><dd><?= esc($d['desde'] ?? '') ?></dd><dt>A</dt><dd><?= esc($d['hasta'] ?? '') ?></dd></dl>
                                <?php if ($t['tipo'] === 'mover_copia'): ?>
                                    <span class="sp-meta"><?php if ($destino): ?>En <?= esc(silo_unidad_nombre($destino)) ?><?= (int) $destino['id'] === (int) $t['unidad_id'] ? ', el mismo disco' : '' ?><?php else: ?><span class="e-warn">No hay ningún USB con sitio: da de alta uno y vuelve a escanear.</span><?php endif; ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($t['error']): ?><span class="sp-meta e-bad"><?= esc($t['error']) ?></span><?php endif; ?>
                        </div>
                        <?php if (! $verCerradas && $esCopia && ($t['tipo'] === 'renombrar_copia' || $destino)): ?>
                            <form method="post" action="<?= site_url('silo/reubicacion/' . $t['id'] . '/hecha') ?>" onsubmit="return confirm('¿Ya está hecho en el USB? Aquí solo se actualiza el catálogo.')">
                                <?= csrf_field() ?>
                                <button type="submit" class="fv-btn"><i class="bi bi-check2"></i>Hecho</button>
                            </form>
                        <?php else: ?>
                            <span class="fv-estado <?= $color ?>"><?= esc($estado) ?></span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
