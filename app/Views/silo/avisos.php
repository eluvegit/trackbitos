<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Avisos: a la izquierda cómo está todo ahora (último escaneo de cada
 * unidad); a la derecha, el historial por días.
 *
 * @var array   $porUnidad        SiloEventoModel::ultimoEscaneoPorUnidad()
 * @var array   $unidades         todas las unidades, por id
 * @var array   $historial        SiloEventoModel::historial() + `resuelto`
 * @var array   $tiposConEventos  tipos con algo en el historial
 * @var ?string $tipo             filtro activo
 * @var int     $idsSinExplicar
 * @var array   $catalogoMasNuevo
 */

// tipo => [título en plural, color, qué hacer]: lo que puede dejar un escaneo.
$tipoInfo = [
    'id_duplicado'         => ['ID duplicados', 'mal', 'Dos carpetas con el mismo ID: solo una llega al catálogo. Renombra la otra con un ID nuevo.'],
    'error_ingesta'        => ['No se han podido catalogar', 'mal', 'Estas carpetas no se pudieron dar de alta o actualizar.'],
    'hash_distinto'        => ['Contenido distinto con la misma fecha', 'mal', 'Mismo tamaño y fecha que la última vez, pero otro contenido: puede estar fallando el disco. Compáralo con otra copia.'],
    'ficheros_cambiados'   => ['Carpetas con cambios', 'info', 'Se añadieron, borraron o modificaron ficheros desde el escaneo anterior.'],
    'carpeta_desaparecida' => ['Carpetas desaparecidas', 'ojo', 'Ya no estaban en el Maestro y han salido del catálogo.'],
];
$motivoInfo = [
    'no_es_pieza'   => 'Sin ID al principio',
    'no_es_carpeta' => 'Ficheros sueltos en la raíz',
    'prefijo'       => 'Empiezan por «.», «_» o «~»',
    'lista_negra'   => 'En la lista de ignoradas',
];
// tipo => [nombre, icono, color]
$historialInfo = [
    'escaneo'              => ['Escaneo', 'bi-arrow-repeat', ''],
    'copia'                => ['Copia a USB', 'bi-usb-drive', ''],
    'copia_error'          => ['Error al copiar', 'bi-exclamation-triangle', 'mal'],
    'copia_sobrante'       => ['Sobra en el USB', 'bi-folder-minus', 'ojo'],
    'ficheros_cambiados'   => ['Cambios', 'bi-pencil-square', 'info'],
    'carpeta_desaparecida' => ['Desaparecida', 'bi-folder-x', 'ojo'],
    'id_duplicado'         => ['ID duplicado', 'bi-files', 'mal'],
    'error_ingesta'        => ['Error al catalogar', 'bi-x-octagon', 'mal'],
    'hash_distinto'        => ['Contenido distinto', 'bi-shield-exclamation', 'mal'],
    'catalogo_mas_nuevo'   => ['Réplica más nueva', 'bi-database-exclamation', 'mal'],
    'catalogo_restaurado'  => ['Catálogo restaurado', 'bi-database-check', 'bien'],
    'carpeta_saltada'      => ['Ignorada', 'bi-eye-slash', ''],
];

// Por la pegatina (A64-1); sin ella, nivel y número.
$unidadNombre = static function ($id) use ($unidades): string {
    $u = $unidades[(int) $id] ?? null;
    if (! $u) {
        return $id ? 'Unidad ' . (int) $id : '';
    }
    $etiqueta = trim((string) $u['etiqueta']);

    return $etiqueta !== '' ? silo_nombre_sin_contenido($etiqueta) : 'Nivel ' . (int) $u['nivel'] . ' #' . (int) $u['numero'];
};
// «408 ingestada(s), 0 error(es).» → «408 en el catálogo»: sin ceros ni «(s)».
$resumen = static function (?string $detalle): string {
    $partes = [];
    foreach (explode(', ', rtrim((string) $detalle, '.')) as $p) {
        if (! preg_match('/^([\d.]+)\s/', $p, $m)) {
            return str_replace('Mismo id_negocio', 'Mismo ID', (string) $detalle);
        }
        if ((float) $m[1] == 0) {
            continue;
        }
        $uno      = $m[1] === '1';
        $p        = preg_replace(['/\(s\)/', '/\(es\)/'], [$uno ? '' : 's', $uno ? '' : 'es'], $p);
        $partes[] = preg_replace(['/ingestadas?$/', '/saltada(s?)$/'], ['en el catálogo', 'ignorada$1'], $p);
    }

    return $partes ? implode(' · ', $partes) : 'Sin cambios';
};
$fecha = static fn (string $f): string => match (substr($f, 0, 10)) {
    date('Y-m-d')                      => 'Hoy',
    date('Y-m-d', strtotime('-1 day')) => 'Ayer',
    default                            => date('d/m/Y', strtotime($f)),
};

$problemas = static function (array $eventos): int {
    return count(array_filter($eventos, static fn ($e) => in_array($e['tipo'], \App\Models\SiloEventoModel::TIPOS_PROBLEMA, true)));
};
$total = count($catalogoMasNuevo) + $idsSinExplicar;
foreach ($porUnidad as $b) {
    $total += $problemas($b['eventos']);
}

$porDia = [];
foreach ($historial as $e) {
    $porDia[substr((string) $e['ultima'], 0, 10)][] = $e;
}
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <nav class="fv-crumbs"><a href="<?= site_url('silo') ?>">Silo</a><i class="bi bi-chevron-right"></i><span class="t1">Avisos</span></nav>
            <div class="fv-acciones">
                <a class="fv-gbtn" href="<?= site_url('silo/tareas') ?>"><i class="bi bi-list-check"></i>Tareas</a>
                <a class="fv-gbtn" href="<?= site_url('silo/ids') ?>"><i class="bi bi-123"></i>ID sin carpeta</a>
                <a class="fv-gbtn" href="<?= site_url('silo/ayuda') ?>"><i class="bi bi-question-circle"></i>Ayuda</a>
            </div>
        </div>
        <h1>Avisos</h1>
    </div>

    <div class="sv-dos">
        <div class="sv-ahora">
            <div class="sv-ficha sv-estado <?= $total ? 'ojo' : 'bien' ?>">
                <i class="bi <?= $total ? 'bi-bell' : 'bi-check2-circle' ?>"></i>
                <div>
                    <b><?= $total ? ($total === 1 ? '1 cosa por mirar' : $total . ' cosas por mirar') : 'Todo en orden' ?></b>
                    <small><?= $total ? 'Las tienes aquí debajo.' : 'Nada pendiente en el último escaneo.' ?></small>
                </div>
            </div>

            <?php foreach ($catalogoMasNuevo as $e): ?>
                <div class="sv-panel sv-aviso-ficha mal" role="alert">
                    <b><i class="bi bi-database-exclamation"></i>La web va por detrás de un disco</b>
                    <p><?= esc($e['detalle']) ?></p>
                    <small><?= esc($unidadNombre($e['unidad_id'])) ?> · <?= esc($fecha($e['creado_en'])) ?></small>
                </div>
            <?php endforeach; ?>

            <?php if ($idsSinExplicar): ?>
                <a class="sv-panel sv-aviso-ficha ojo" href="<?= site_url('silo/ids') ?>">
                    <b><i class="bi bi-question-diamond"></i><?= $idsSinExplicar === 1 ? '1 ID sin carpeta y sin explicar' : $idsSinExplicar . ' ID sin carpeta y sin explicar' ?><i class="bi bi-arrow-right fin"></i></b>
                    <p>Mira si se borró por descuido o apunta el motivo.</p>
                </a>
            <?php endif; ?>

            <?php if (! $porUnidad): ?>
                <div class="sv-panel sv-vacio">Todavía no se ha escaneado ningún disco.</div>
            <?php endif; ?>

            <?php foreach ($porUnidad as $unidadId => $bloque): ?>
                <?php
                $porTipo = [];
                foreach ($bloque['eventos'] as $e) {
                    $porTipo[$e['tipo']][] = $e;
                }
                $porMotivo = [];
                foreach ($porTipo['carpeta_saltada'] ?? [] as $e) {
                    $porMotivo[(string) $e['motivo']][] = $e['referencia'];
                }
                $saltadas = count($porTipo['carpeta_saltada'] ?? []);
                ?>
                <section class="sv-panel sv-escaneo">
                    <h2><i class="bi bi-hdd"></i><a href="<?= site_url('silo/unidades/' . $unidadId) ?>"><?= esc($unidadNombre($unidadId)) ?></a></h2>
                    <p class="sv-nota">Último escaneo: <?= esc(mb_strtolower($fecha($bloque['escaneo']['creado_en']))) ?>, <?= esc(substr((string) $bloque['escaneo']['creado_en'], 11, 5)) ?></p>
                    <p><?= esc($resumen($bloque['escaneo']['detalle'])) ?></p>

                    <?php foreach ($tipoInfo as $clave => [$titulo, $color, $ayuda]): ?>
                        <?php if (empty($porTipo[$clave])) { continue; } ?>
                        <details class="sv-grupo-aviso <?= $color ?>" <?= $color !== 'info' ? 'open' : '' ?>>
                            <summary><b><?= esc($titulo) ?></b><span><?= count($porTipo[$clave]) ?></span></summary>
                            <p class="sv-nota"><?= esc($ayuda) ?></p>
                            <ul>
                                <?php foreach ($porTipo[$clave] as $e): ?>
                                    <li><?= esc($e['referencia']) ?><?php if (! empty($e['detalle'])): ?><small><?= esc($resumen($e['detalle'])) ?></small><?php endif; ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endforeach; ?>

                    <?php if ($saltadas): ?>
                        <details class="sv-grupo-aviso">
                            <summary><b>Ignoradas</b><span><?= $saltadas ?></span></summary>
                            <?php foreach ($porMotivo as $motivo => $nombres): ?>
                                <p class="sv-nota"><?= esc($motivoInfo[$motivo] ?? $motivo) ?></p>
                                <ul><?php foreach ($nombres as $n): ?><li><?= esc($n) ?></li><?php endforeach; ?></ul>
                            <?php endforeach; ?>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>

        <section class="sv-panel sv-historial" id="historial">
            <h2><i class="bi bi-clock-history"></i>Historial</h2>
            <nav class="sv-chips antes" aria-label="Filtrar el historial">
                <a class="sv-chip <?= $tipo === null ? 'puesto' : '' ?>" <?= $tipo === null ? 'aria-current="true"' : '' ?> href="<?= site_url('silo/avisos') ?>#historial">Todo</a>
                <?php foreach ($historialInfo as $clave => [$texto]): ?>
                    <?php if ($tipo === $clave || in_array($clave, $tiposConEventos, true)): ?>
                        <a class="sv-chip <?= $tipo === $clave ? 'puesto' : '' ?>" <?= $tipo === $clave ? 'aria-current="true"' : '' ?> href="<?= site_url('silo/avisos?tipo=' . $clave) ?>#historial"><?= esc($texto) ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <?php if ($tipo === null): ?><p class="sv-nota">Sin las carpetas ignoradas, que se repiten en cada escaneo: están en su filtro.</p><?php endif; ?>
            <?php if (! $historial): ?><p class="sv-nota">Nada que mostrar.</p><?php endif; ?>

            <?php foreach ($porDia as $dia => $eventos): ?>
                <h3><?= esc($fecha($dia)) ?></h3>
                <ul class="sv-eventos">
                    <?php foreach ($eventos as $e): ?>
                        <?php
                        [$texto, $icono, $color] = $historialInfo[$e['tipo']] ?? [$e['tipo'], 'bi-dot', ''];
                        $veces  = (int) $e['veces'];
                        $unidad = $unidadNombre($e['unidad_id']);
                        ?>
                        <li class="<?= $e['resuelto'] ? 'resuelto' : $color ?>">
                            <i class="bi <?= $icono ?>"></i>
                            <div>
                                <b><?= esc($texto) ?></b><?php if ($unidad !== ''): ?> <span><?= esc($unidad) ?></span><?php endif; ?>
                                <?php if ($e['resuelto']): ?><em>Resuelto</em><?php endif; ?>
                                <?php if (! empty($e['referencia'])): ?><p><?= esc($e['referencia']) ?></p><?php endif; ?>
                                <?php if (! empty($e['motivo'])): ?><small><?= esc($motivoInfo[$e['motivo']] ?? $e['motivo']) ?></small><?php endif; ?>
                                <?php if (! empty($e['detalle'])): ?><small><?= esc($resumen($e['detalle'])) ?></small><?php endif; ?>
                            </div>
                            <time datetime="<?= esc($e['ultima'], 'attr') ?>"><?= esc(substr((string) $e['ultima'], 11, 5)) ?><?php if ($veces > 1): ?><small><?= $veces ?> veces desde el <?= esc(date('d/m', strtotime($e['primera']))) ?></small><?php endif; ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </section>
    </div>
</div>
<?= $this->endSection() ?>
