<?php
/**
 * «Recuerdos»: todas las carpetas de Silo por su portada. Variables:
 * $carpetas (Web::galeria) y $hoy (fotos de tal día como hoy). Se filtra y
 * se ordena en el navegador: silo-recuerdos.js.
 */
$this->extend('layouts/default');
$this->section('content');

$ver   = static fn (string $f): string => base_url('assets/' . $f) . '?v=' . (int) @filemtime(FCPATH . 'assets/' . $f);
$datos = ['carpetas' => $carpetas, 'hoy' => $hoy, 'base' => rtrim(site_url('silo/media'), '/') . '/', 'ficha' => rtrim(site_url('silo'), '/') . '/'];
$meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@200;300;400;500;600&display=swap">
<link rel="stylesheet" href="<?= $ver('css/silo-galeria.css') ?>">

<div class="sg" id="sg">
    <header class="sg-cab sr-cab">
        <a class="sg-red" href="<?= site_url('silo') ?>" aria-label="Volver a Silo" title="Volver a Silo"><i class="bi bi-chevron-left"></i></a>
        <h1>Recuerdos</h1>
        <label class="sr-buscar"><i class="bi bi-search" aria-hidden="true"></i><input type="search" id="srQ" placeholder="Sitio, persona, año o ID" aria-label="Buscar" autocomplete="off"></label>
    </header>

    <div class="sr-cats" id="srCats" role="group" aria-label="Categoría"></div>

    <div class="sg-barra">
        <div class="sg-filtros" id="srFiltros"></div>
        <label class="sr-orden"><span class="visually-hidden">Orden</span>
            <select id="srOrden">
                <option value="recientes">Más recientes</option>
                <option value="antiguas">Más antiguas</option>
                <option value="alta">Últimas añadidas</option>
                <option value="alta-asc">Primeras añadidas</option>
                <option value="grandes">Las que más ocupan</option>
            </select>
        </label>
        <div class="sg-modo" id="srModo" role="group" aria-label="Cómo verlo">
            <button type="button" data-modo="mosaico" aria-pressed="true" aria-label="Mosaico" title="Mosaico"><i class="bi bi-columns-gap"></i></button>
            <button type="button" data-modo="lista" aria-pressed="false" aria-label="Lista" title="Lista"><i class="bi bi-list-ul"></i></button>
        </div>
    </div>

    <?php if ($hoy): ?>
        <section class="sr-hoy" id="srHoy">
            <div><b><?= date('j') ?></b><h2>Un día como hoy</h2><p><?= $meses[date('n') - 1] ?>, en otros años</p></div>
            <div class="sr-tira" id="srHoyTira"></div>
        </section>
    <?php endif; ?>

    <section class="sr-gente" id="srGente"><h2>Personas</h2><div class="sr-circulos" id="srPersonas"></div></section>

    <nav class="sg-dias" id="sgDias" aria-label="Ir a un año" hidden></nav>
    <div id="srCarpetas"></div>
    <p class="sg-vacio" id="srVacio" hidden>No hay carpetas que coincidan. <button type="button" id="srLimpiar" class="sg-pil">Quitar filtros</button></p>
</div>

<script type="application/json" id="srJson"><?= json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="<?= $ver('js/silo-ui.js') ?>" defer></script>
<script src="<?= $ver('js/silo-recuerdos.js') ?>" defer></script>
<?php $this->endSection(); ?>
