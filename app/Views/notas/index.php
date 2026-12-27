<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
$css = static fn (string $f) => base_url('assets/css/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/css/' . $f) ?: 1);
$enJournal = session('en_journal');
$enTareas  = session('en_tareas');
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="<?= $css('ficha-variante.css') ?>">
<link rel="stylesheet" href="<?= $css('recordatorios.css') ?>">
<link rel="stylesheet" href="<?= $css('notas.css') ?>">

<div class="fv rc nt">
    <div class="fv-top">
        <div class="fv-crumbs"><?php if ($sola): ?><a href="<?= site_url('notas') ?>">Notas</a><i class="bi bi-chevron-right"></i><span>#<?= $notas[0]['id'] ?></span><?php else: ?><span>Notas</span><?php endif; ?></div>
        <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('braintogram/ayuda') ?>#notas"><i class="bi bi-telegram"></i>Desde el bot</a></div>
    </div>

    <div class="rc-h1"><h1><?= $sola ? 'Nota #' . $notas[0]['id'] : 'Notas' ?></h1></div>

    <?php if (session('error')): ?><div class="nt-aviso mal" role="alert"><?= esc(session('error')) ?></div><?php endif; ?>
    <?php if ($enTareas): ?>
        <div class="nt-aviso" role="status">Ya está en Tareas. <a href="<?= site_url('tareas/' . $enTareas) ?>">Abrir la tarea</a></div>
    <?php endif; ?>
    <?php if ($enJournal): ?>
        <div class="nt-aviso" role="status">«<?= esc($enJournal['titulo']) ?>» ya está en Journal, en <?= esc($enJournal['categoria']) ?>. <a href="<?= site_url('journal/edit/' . $enJournal['id']) ?>">Abrir la tarea</a></div>
    <?php endif; ?>

    <?php if (! $archivadas && ! $sola): ?>
        <form class="nt-alta" method="post" action="<?= site_url('notas/crear') ?>">
            <?= csrf_field() ?>
            <textarea class="fv-input nt-area" name="texto" rows="2" required placeholder="Apunta lo que sea…" aria-label="Nota nueva"></textarea>
            <button class="fv-btn fv-btn-pri">Guardar</button>
        </form>
    <?php endif; ?>

    <?php if (! $sola): ?>
    <div>
        <nav class="rc-nav" aria-label="Qué notas ver">
            <a href="<?= site_url('notas') ?>" class="<?= $archivadas ? '' : 'on' ?>">Notas <small><?= $nActivas ?></small></a>
            <a href="<?= site_url('notas') ?>?ver=archivadas" class="<?= $archivadas ? 'on' : '' ?>">Archivadas <small><?= $nArchivo ?></small></a>
        </nav>
    </div>

    <form class="rc-herr" method="get" action="<?= site_url('notas') ?>">
        <?php if ($archivadas): ?><input type="hidden" name="ver" value="archivadas"><?php endif; ?>
        <input class="fv-input" type="search" name="q" value="<?= esc($q, 'attr') ?>" placeholder="Buscar en las notas" aria-label="Buscar en las notas">
        <button class="fv-btn">Buscar</button>
        <?php if ($q !== ''): ?><a class="fv-gbtn" href="<?= site_url('notas') . ($archivadas ? '?ver=archivadas' : '') ?>">Quitar búsqueda</a><?php endif; ?>
    </form>
    <?php endif; ?>

    <?php if (! $notas): ?>
        <p class="rc-vacio"><?= $q !== '' ? 'Ninguna nota contiene «' . esc($q) . '».' : ($archivadas ? 'No hay notas archivadas.' : 'No hay notas. Escribe una arriba o mándale al bot «nota …».') ?></p>
    <?php endif; ?>

    <?php foreach ($notas as $n): ?>
        <?php $titulo = mb_substr(trim(strtok($n['texto'], "\n")), 0, 255); ?>
        <article class="fv-panel nt-nota" id="nota-<?= $n['id'] ?>">
            <div class="nt-texto"><?= esc($n['texto']) ?></div>
            <div class="nt-pie">
                <span class="nt-fecha"><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?><?php if ($n['chat_id']): ?> · <i class="bi bi-telegram" title="Desde el bot"></i><?php endif; ?></span>
                <?php if ($n['tarea_id']): ?>
                    <a class="fv-gbtn" href="<?= site_url('tareas/' . $n['tarea_id']) ?>"><i class="bi bi-check2-square"></i>En Tareas</a>
                <?php else: ?>
                    <button type="button" class="fv-gbtn" data-abre="tarea-<?= $n['id'] ?>" aria-expanded="false"><i class="bi bi-check2-square"></i>Pasar a tarea</button>
                <?php endif; ?>
                <?php if ($n['task_id']): ?>
                    <a class="fv-gbtn" href="<?= site_url('journal/edit/' . $n['task_id']) ?>"><i class="bi bi-journal-check"></i>En Journal</a>
                <?php else: ?>
                    <button type="button" class="fv-gbtn" data-abre="journal-<?= $n['id'] ?>" aria-expanded="false"><i class="bi bi-journal-plus"></i>Pasar a Journal</button>
                <?php endif; ?>
                <button type="button" class="fv-gbtn" data-abre="editar-<?= $n['id'] ?>" aria-expanded="false"><i class="bi bi-pencil"></i>Editar</button>
                <form method="post" action="<?= site_url("notas/{$n['id']}/archivar") ?>"><?= csrf_field() ?>
                    <button class="fv-gbtn"><i class="bi bi-<?= $archivadas ? 'arrow-counterclockwise' : 'archive' ?>"></i><?= $archivadas ? 'Recuperar' : 'Archivar' ?></button>
                </form>
                <form method="post" action="<?= site_url("notas/{$n['id']}/borrar") ?>" onsubmit="return confirm('¿Borrar esta nota? No se puede recuperar.')"><?= csrf_field() ?>
                    <button class="fv-gbtn peligro"><i class="bi bi-trash"></i>Borrar</button>
                </form>
            </div>

            <?php if (! $n['tarea_id']): ?>
                <form class="nt-form" id="tarea-<?= $n['id'] ?>" method="post" action="<?= site_url("notas/{$n['id']}/tarea") ?>" hidden>
                    <?= csrf_field() ?>
                    <label>Título de la tarea<input class="fv-input" name="titulo" maxlength="255" required value="<?= esc($titulo, 'attr') ?>"></label>
                    <div class="nt-listas" role="group" aria-label="¿En qué lista?">
                        <button class="fv-btn fv-btn-pri" name="lista" value="1"><?= esc($niveles[1]) ?></button>
                        <button class="fv-btn" name="lista" value="hoy"><i class="bi bi-sun"></i>Hoy</button>
                        <?php foreach (array_slice($niveles, 1, null, true) as $nv => $nombre): ?><button class="fv-btn" name="lista" value="<?= $nv ?>"><?= esc($nombre) ?></button><?php endforeach; ?>
                    </div>
                </form>
            <?php endif; ?>
            <?php if (! $n['task_id']): ?>
                <form class="nt-form" id="journal-<?= $n['id'] ?>" method="post" action="<?= site_url("notas/{$n['id']}/journal") ?>" hidden>
                    <?= csrf_field() ?>
                    <label>Título de la tarea<input class="fv-input" name="titulo" maxlength="255" required value="<?= esc($titulo, 'attr') ?>"></label>
                    <label>Categoría
                        <select class="fv-input" name="categoria_id" required>
                            <option value="">Elige una</option>
                            <?php foreach ($categorias as $c): ?><option value="<?= $c['id'] ?>"><?= esc($c['name']) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <button class="fv-btn fv-btn-pri">Crear tarea</button>
                </form>
            <?php endif; ?>
            <form class="nt-form" id="editar-<?= $n['id'] ?>" method="post" action="<?= site_url("notas/{$n['id']}/editar") ?>" hidden>
                <?= csrf_field() ?>
                <textarea class="fv-input nt-area" name="texto" rows="<?= min(12, 2 + substr_count($n['texto'], "\n")) ?>" required aria-label="Texto de la nota"><?= "\n" . esc($n['texto']) ?></textarea>
                <button class="fv-btn fv-btn-pri">Guardar cambios</button>
            </form>
        </article>
    <?php endforeach; ?>

    <?php if ($pager->getPageCount() > 1): ?><div><?= $pager->links() ?></div><?php endif; ?>
</div>

<script>
document.querySelectorAll('.nt [data-abre]').forEach(function (b) {
    b.addEventListener('click', function () {
        var nota = b.closest('.nt-nota'), form = document.getElementById(b.dataset.abre), abrir = form.hidden;
        nota.querySelectorAll('.nt-form').forEach(function (f) { f.hidden = true; });
        nota.querySelectorAll('[data-abre]').forEach(function (o) { o.setAttribute('aria-expanded', 'false'); });
        form.hidden = !abrir;
        b.setAttribute('aria-expanded', String(abrir));
        if (abrir) form.querySelector('input:not([type=hidden]), textarea').focus();
    });
});
</script>
<?= $this->endSection() ?>
