<?php
/**
 * Ficha de una carpeta: mosaico por días o lista de ficheros, visor y panel
 * de datos. Comportamiento en silo-ui.js + silo-galeria.js; los datos van en
 * #sgJson. Sin copias web (o aún sin subir) se queda en la lista.
 */
$this->extend('layouts/default');
$this->section('content');

$ver     = static fn (string $f): string => base_url('assets/' . $f) . '?v=' . (int) @filemtime(FCPATH . 'assets/' . $f);
$partes  = silo_carpeta_partes($pieza + ['atributos' => $atributos, 'categoria_nombre' => $categoria['nombre'] ?? '']);
$cuando  = silo_fecha_carpeta($pieza);
$nVideos = count(array_filter($ficheros, static fn ($f) => $f['tipo'] === 'video'));
$nFotos  = count(array_filter($ficheros, static fn ($f) => $f['tipo'] === 'foto'));
$nOtros  = count($ficheros) - $nFotos - $nVideos;
$cuantos = array_filter([
    $nFotos ? $nFotos . ($nFotos === 1 ? ' foto' : ' fotos') : '',
    $nVideos ? $nVideos . ($nVideos === 1 ? ' vídeo' : ' vídeos') : '',
    $nOtros ? $nOtros . ' de otro tipo' : '',
]);
$original = '';
foreach ($ubicaciones as $u) {
    if ((int) $u['copia'] === 1) {
        $original = trim(($u['unidad_etiqueta'] ?? '') . ' · ' . $u['ruta_relativa'], ' ·');
        break;
    }
}
$galeria = static fn (array $q): string => site_url('silo/galeria') . '?' . http_build_query($q);
$datos   = [
    'media'    => $media,
    'ficheros' => array_map(static fn ($f) => [(int) $f['id'], $f['nombre'], $f['tipo'], (int) $f['tamano_bytes']], $ficheros),
    'base'     => rtrim(site_url('silo/media'), '/') . '/',
    'original' => $original,
];
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@200;300;400;500;600&display=swap">
<link rel="stylesheet" href="<?= $ver('css/silo-galeria.css') ?>">

<div class="sg" id="sg">
    <header class="sg-cab">
        <a class="sg-red" id="sgVolver" href="<?= $desde ? site_url('silo/unidades/' . $desde['id']) : site_url('silo') ?>" aria-label="Volver" title="Volver"><i class="bi bi-chevron-left"></i></a>
        <div class="sg-tit">
            <h1><?= esc(silo_titulo_carpeta($partes)) ?></h1>
            <p><?= esc(implode(' · ', array_filter([$cuando, implode(', ', $partes['lugares']), implode(' y ', $cuantos)]))) ?></p>
        </div>
        <button type="button" class="sg-red" id="sgInfo" aria-label="Datos de la carpeta" title="Datos de la carpeta"><i class="bi bi-info-lg"></i></button>
        <?php if ($media): ?>
            <button type="button" class="sg-red sg-acento" id="sgPase" aria-label="Pase de fotos" title="Pase de fotos"><i class="bi bi-play-fill"></i></button>
        <?php endif; ?>
    </header>

    <?php if (session('success')): ?>
        <p class="sg-aviso" role="status"><i class="bi bi-check2"></i> <?= esc(session('success')) ?></p>
    <?php endif; ?>

    <?php if ($ficheros): ?>
        <div class="sg-barra">
            <div class="sg-filtros" id="sgFiltros" role="group" aria-label="Qué ver">
                <button type="button" data-ver="todo" aria-pressed="true">Todo</button>
                <?php if ($nFotos && $nVideos): ?>
                    <button type="button" data-ver="foto" aria-pressed="false">Fotos <span><?= $nFotos ?></span></button>
                    <button type="button" data-ver="video" aria-pressed="false">Vídeos <span><?= $nVideos ?></span></button>
                <?php endif; ?>
            </div>
            <?php if ($media): ?>
                <div class="sg-modo" id="sgModo" role="group" aria-label="Cómo verlo">
                    <button type="button" data-modo="dias" aria-pressed="true"><i class="bi bi-columns-gap"></i> Días</button>
                    <button type="button" data-modo="lista" aria-pressed="false"><i class="bi bi-list-ul"></i> Lista</button>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (! $media && $proxies): ?>
        <div class="sg-proxies">
            <?php foreach ($proxies as $p): ?><img src="<?= esc(silo_proxy_url($p['url'])) ?>" alt="" loading="lazy"><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <nav class="sg-dias" id="sgDias" aria-label="Ir a un día" hidden></nav>
    <div id="sgMosaico"></div>
    <div class="sg-lista" id="sgLista" hidden></div>
    <?php if (! $ficheros): ?><p class="sg-vacio">Esta carpeta aún no tiene ficheros registrados.</p><?php endif; ?>
</div>

<dialog class="sg-hoja" id="sgHoja" aria-labelledby="sgHojaT">
    <header>
        <h2 id="sgHojaT">Datos de la carpeta</h2>
        <button type="button" class="sg-red" id="sgHojaX" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
    </header>

    <dl class="sg-fichas">
        <div class="ancha"><dt>Fecha</dt><dd><?= esc(mb_strtoupper(mb_substr($cuando, 0, 1)) . mb_substr($cuando, 1)) ?></dd></div>
        <div><dt>Ocupa</dt><dd><?= esc(str_replace('.', ',', silo_formatear_tamano((int) $pieza['tamano_bytes']))) ?></dd></div>
        <div><dt>ID</dt><dd><?= esc($pieza['id_negocio']) ?></dd></div>
        <?php foreach ([['Fotos', $nFotos], ['Vídeos', $nVideos], ['Otros', $nOtros]] as [$t, $n]): ?>
            <?php if ($n): ?><div><dt><?= $t ?></dt><dd><?= $n ?></dd></div><?php endif; ?>
        <?php endforeach; ?>
    </dl>

    <div class="sg-chips">
        <?php if ($partes['categoria'] !== ''): ?>
            <a href="<?= esc($galeria(['cat' => $partes['categoria']]), 'attr') ?>"><i class="bi bi-collection"></i><?= esc($partes['categoria']) ?></a>
        <?php endif; ?>
        <?php foreach ([['bi-calendar-event', $partes['eventos'], 'q'], ['bi-geo-alt', $partes['lugares'], 'q'], ['bi-person', $partes['personas'], 'persona']] as [$ic, $lista, $campo]): ?>
            <?php foreach ($lista as $n): ?>
                <a href="<?= esc($galeria([$campo => $n]), 'attr') ?>"><i class="bi <?= $ic ?>"></i><?= esc($n) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php foreach ([$pieza['tipo'] ?? '', $pieza['fuente'] ?? '', ...array_merge(...array_values($partes['otros']) ?: [[]])] as $n): ?>
            <?php if ($n): ?><span><i class="bi bi-tag"></i><?= esc($n) ?></span><?php endif; ?>
        <?php endforeach; ?>
    </div>

    <?php if (! empty($pieza['notas'])): ?><p class="sg-notas"><?= nl2br(esc($pieza['notas'])) ?></p><?php endif; ?>

    <h3>Dónde está guardada</h3>
    <?php if (! $ubicaciones): ?>
        <p class="sg-vacio">Aún no consta en ningún disco: aparecerá cuando se escanee.</p>
    <?php else: ?>
        <ol class="sg-copias">
            <?php $copiaLabel = [1 => 'Maestro', 2 => 'Copia por año', 3 => 'Copia por temática']; ?>
            <?php foreach ($ubicaciones as $u): ?>
                <li>
                    <div class="sg-copia">
                        <span><?= esc($copiaLabel[(int) $u['copia']] ?? 'Copia ' . $u['copia']) ?></span>
                        <a href="<?= site_url('silo/unidades/' . $u['unidad_id']) ?>"><?= esc($u['unidad_etiqueta'] ?: 'Nivel ' . (int) $u['nivel'] . ' #' . (int) $u['numero']) ?></a>
                        <code><?= esc($u['ruta_relativa']) ?></code>
                        <?php if ($r = $reubicaciones[(int) $u['id']] ?? null): ?>
                            <?php $esMover = $r['tipo'] === 'mover_copia'; ?>
                            <div class="sg-pend">
                                <p><?= $esMover ? 'Pendiente de mover a' : 'Pendiente de renombrar a' ?> <b><?= esc($r['datos']['hasta'] ?? '') ?></b><?php if ($esMover): ?><?= $r['destino'] ? ' en ' . esc($r['destino']['etiqueta'] ?: 'Nivel ' . (int) $r['destino']['nivel'] . ' #' . (int) $r['destino']['numero']) : '. No hay unidad de destino con sitio.' ?><?php endif; ?></p>
                                <?php if (! $esMover || $r['destino']): ?>
                                    <form method="post" action="<?= site_url('silo/reubicacion/' . $r['id'] . '/hecha') ?>" onsubmit="return confirm('¿Ya está <?= $esMover ? 'movida' : 'renombrada' ?> en disco? Solo actualiza el catálogo.')">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="sg-pil"><i class="bi bi-check2"></i> Ya está hecho</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="<?= site_url('silo/ubicacion/' . $u['id'] . '/borrar') ?>" onsubmit="return confirm('¿Quitar esta ubicación? (limpieza de una ingesta equivocada, no mueve nada en disco)')">
                        <?= csrf_field() ?>
                        <button type="submit" class="sg-x" aria-label="Quitar esta ubicación" title="Quitar esta ubicación"><i class="bi bi-x-lg"></i></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>

    <p class="sg-corrige">¿Hay algo mal? Cambia el nombre de la carpeta en el Maestro y ejecuta <code>silo</code>. <a href="<?= site_url('silo/ayuda/sesion') ?>#nombre-carpeta">Cómo se hace</a></p>
    <footer>
        <?php // La fecha, el tema y lo demás salen del nombre en cada escaneo: se corrige en el Maestro, no aquí. ?>
        <button type="button" class="sg-pil sg-pil-ac" id="sgCopiar" data-nombre="<?= esc($pieza['nombre_carpeta'], 'attr') ?>"><i class="bi bi-clipboard"></i> <span>Copiar nombre</span></button>
        <form method="post" action="<?= site_url('silo/' . $pieza['id'] . '/borrar') ?>" onsubmit="return confirm('¿Eliminar esta pieza del catálogo?')">
            <?= csrf_field() ?>
            <button type="submit" class="sg-pil sg-pil-mal"><i class="bi bi-trash"></i> Eliminar del catálogo</button>
        </form>
    </footer>
</dialog>

<?php if ($media): ?><?= $this->include('silo/_galeria_media') ?><?php endif; ?>

<script type="application/json" id="sgJson"><?= json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="<?= $ver('js/silo-ui.js') ?>" defer></script>
<script src="<?= $ver('js/silo-galeria.js') ?>" defer></script>
<?php $this->endSection(); ?>
