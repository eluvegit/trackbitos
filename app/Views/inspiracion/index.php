<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
/**
 * Inspiración — galería.
 *
 * @var array    $imagenes   primera página
 * @var bool     $hayMas
 * @var int      $total      con los filtros puestos
 * @var int      $enTotal    sin filtros
 * @var array    $f          filtros (q, cat, tag, color, fav)
 * @var array    $categorias con n
 * @var array    $etiquetas  etiqueta, n
 * @var int      $pendientes sin clasificar todavía
 * @var int|null $abrir      imagen que abrir al entrar
 */
use App\Services\InspiracionServicio;
?>
<div class="fv rc in" id="inspiracion">
    <?= view('inspiracion/_cabecera', [
        'activa'   => 'galeria',
        'titulo'   => 'Inspiración',
        'sub'      => '<span>' . $enTotal . ' ' . ($enTotal === 1 ? 'imagen' : 'imágenes') . '</span><span class="fv-dot"></span><span>Mándalas al bot de Telegram, o arrástralas o pégalas aquí</span>',
        'acciones' => '<button type="button" class="fv-btn" id="inRecuperar" title="Trae las imágenes que ya le habías mandado al bot y no están aquí"><i class="bi bi-telegram"></i>Recuperar antiguas</button>'
                    . '<button type="button" class="fv-btn fv-btn-pri" id="inSubir"><i class="bi bi-plus-lg"></i>Subir</button>',
    ]) ?>
    <input type="file" id="inFichero" accept="image/*" multiple hidden>

    <div class="in-estado" id="inEstado" role="status" hidden></div>

    <form class="in-filtros" id="inFiltros" action="<?= site_url('inspiracion') ?>" autocomplete="off">
        <div class="in-fila">
            <label class="in-q"><i class="bi bi-search"></i><input type="search" name="q" class="fv-input" value="<?= esc($f['q'], 'attr') ?>" placeholder="Buscar: contraluz con humo, taberna, plano cenital…" aria-label="Buscar"></label>
            <div class="in-tag"><input type="text" name="tag" class="fv-input" list="inEtiquetas" value="<?= esc($f['tag'], 'attr') ?>" placeholder="Etiqueta" aria-label="Etiqueta"></div>
            <datalist id="inEtiquetas"><?php foreach ($etiquetas as $e): ?><option value="<?= esc($e['etiqueta'], 'attr') ?>"><?= (int) $e['n'] ?></option><?php endforeach; ?></datalist>
            <label class="in-chip in-chip-fav"><input type="checkbox" name="fav" value="1"<?= $f['fav'] ? ' checked' : '' ?>><span><i class="bi bi-star-fill"></i>Favoritas</span></label>
        </div>
        <div class="in-chips">
            <label class="in-chip"><input type="radio" name="cat" value=""<?= $f['cat'] ? '' : ' checked' ?>><span>Todas</span></label>
            <?php foreach ($categorias as $c): ?>
                <label class="in-chip"><input type="radio" name="cat" value="<?= (int) $c['id'] ?>"<?= $f['cat'] === (int) $c['id'] ? ' checked' : '' ?>><span><?= esc($c['nombre']) ?><small><?= $c['n'] ?></small></span></label>
            <?php endforeach; ?>
        </div>
        <div class="in-colores">
            <?php foreach (InspiracionServicio::COLORES as $n => $hex): ?>
                <label title="<?= ucfirst($n) ?>"><input type="checkbox" name="color" value="<?= $n ?>" aria-label="Color <?= $n ?>"<?= $f['color'] === $n ? ' checked' : '' ?>><span style="background:<?= $hex ?>"></span></label>
            <?php endforeach; ?>
            <span class="in-cuenta" id="inCuenta"><?= $total ?></span>
            <button type="button" class="fv-gbtn" id="inLimpiar" hidden><i class="bi bi-x-lg"></i>Quitar filtros</button>
        </div>
    </form>

    <div class="in-grid" id="inGrid"><?= view('inspiracion/_tarjetas', ['imagenes' => $imagenes]) ?></div>
    <div class="rc-vacio" id="inVacio"<?= $imagenes ? ' hidden' : '' ?>><?= $enTotal ? 'Nada con esos filtros.' : 'Todavía no hay imágenes. Manda una al bot de Telegram y aparecerá aquí ya clasificada.' ?></div>
    <button type="button" class="fv-btn in-mas" id="inMas"<?= $hayMas ? '' : ' hidden' ?>>Ver más</button>

    <div class="in-barra" id="inBarra" hidden>
        <b id="inN"></b>
        <button type="button" class="fv-btn fv-btn-pri" data-llevar><i class="bi bi-box-arrow-in-right"></i>Llevar a…</button>
        <button type="button" class="fv-btn fv-btn-peligro" id="inBorrarSel" aria-label="Borrar"><i class="bi bi-trash"></i></button>
        <button type="button" class="fv-ibtn" id="inSoltar" aria-label="Quitar la selección"><i class="bi bi-x-lg"></i></button>
    </div>

    <dialog class="in-ficha" id="inFicha" aria-label="Imagen">
        <div class="in-ficha-img">
            <a target="_blank" rel="noopener" title="Abrir el original"><img alt=""></a>
            <button type="button" class="in-flecha izq" data-paso="-1" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
            <button type="button" class="in-flecha der2" data-paso="1" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
        </div>
        <form class="in-ficha-txt rc-form">
            <div class="in-ficha-cab">
                <button type="button" class="fv-ibtn" data-fav title="Favorita"><i class="bi bi-star"></i></button>
                <button type="button" class="fv-ibtn" data-ia title="Volver a clasificar con la IA (tiene en cuenta tu nota)"><i class="bi bi-stars"></i></button>
                <a class="fv-ibtn" data-bajar title="Descargar"><i class="bi bi-download"></i></a>
                <button type="button" class="fv-ibtn" data-quitar title="Borrar"><i class="bi bi-trash"></i></button>
                <button type="button" class="fv-ibtn der" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
            </div>
            <label class="rc-campo"><span>Título <em class="in-ia" hidden>IA</em></span><input class="fv-input" name="titulo" maxlength="160"></label>
            <div class="rc-campo"><span>Categorías</span>
                <div class="in-chips"><?php foreach ($categorias as $c): ?><label class="in-chip"><input type="checkbox" name="categorias" value="<?= (int) $c['id'] ?>"><span><?= esc($c['nombre']) ?></span></label><?php endforeach; ?></div>
            </div>
            <label class="rc-campo"><span>Etiquetas <small>(separadas por comas)</small></span><textarea class="fv-input" name="etiquetas" rows="2"></textarea></label>
            <label class="rc-campo"><span>Nota <small>(para qué la quieres)</small></span><textarea class="fv-input" name="nota" rows="2"></textarea></label>
            <label class="rc-campo"><span>Descripción</span><textarea class="fv-input" name="descripcion" rows="5"></textarea></label>
            <p class="in-pie"></p>
            <div class="rc-dialogo-pie">
                <button type="button" class="fv-btn" data-llevar1><i class="bi bi-box-arrow-in-right"></i>Llevar a…</button>
                <button type="submit" class="fv-btn fv-btn-pri">Guardar</button>
            </div>
        </form>
    </dialog>

    <?= view('inspiracion/_llevar') ?>
</div>
<script>window.INSP = <?= json_encode(['base' => site_url('inspiracion'), 'pendientes' => $pendientes, 'abrir' => $abrir], JSON_HEX_TAG) ?>;</script>
<script src="<?= base_url('assets/js/inspiracion.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/inspiracion.js') ?>"></script>
<?= $this->endSection() ?>
