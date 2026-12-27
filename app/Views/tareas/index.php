<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php $v = static fn (string $f) => base_url('assets/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/' . $f) ?: 1); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $v('css/ficha-variante.css') ?>">
<link rel="stylesheet" href="<?= $v('css/recordatorios.css') ?>">
<link rel="stylesheet" href="<?= $v('css/tareas.css') ?>">

<div class="fv rc ta" id="ta" data-url="<?= site_url('tareas') ?>" data-abrir="<?= (int) $abrir ?>">
    <div class="ta-cab">
        <h1 id="taTitulo">Hoy</h1>
        <div class="fv-acciones">
            <a class="ta-ib" href="<?= site_url('notas') ?>" title="Notas" aria-label="Notas"><i class="bi bi-sticky"></i></a>
            <button type="button" class="ta-ib" id="taAjustes" title="Avisos y nombres de los niveles" aria-label="Avisos y nombres de los niveles"><i class="bi bi-sliders"></i></button>
        </div>
    </div>

    <nav class="ta-tabs" id="taTabs" aria-label="Listas"></nav>

    <div id="taLista"></div>

    <form class="ta-alta" id="taAlta" autocomplete="off">
        <input class="fv-input" name="titulo" maxlength="1000" required enterkeyhint="done" aria-label="Tarea nueva">
        <button class="fv-btn fv-btn-pri" aria-label="Añadir"><i class="bi bi-plus-lg"></i></button>
    </form>
</div>

<dialog class="ta-hoja" id="taHoja" aria-label="Tarea"><div class="fv ta"></div></dialog>

<dialog class="ta-hoja" id="taOpc" aria-label="Avisos y niveles">
    <div class="fv ta">
        <div class="ta-hcab"><b>Avisos y niveles</b><button type="button" class="ta-ib" data-cerrar aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>
        <section class="ta-sec">
            <h3>Notificaciones en este dispositivo</h3>
            <p class="ta-ayuda" id="taPushTxt">Comprobando…</p>
            <div class="ta-chips" id="taPushBtns"></div>
        </section>
        <form class="ta-sec" id="taNiveles">
            <h3>Nombres de los niveles</h3>
            <div class="ta-nombres"></div>
            <button class="fv-btn fv-btn-pri">Guardar nombres</button>
        </form>
    </div>
</dialog>

<div class="ta-toast" id="taToast" role="status" hidden></div>

<script type="application/json" id="taEstado"><?= json_encode($estado, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script src="<?= $v('js/tareas.js') ?>"></script>
<?= $this->endSection() ?>
