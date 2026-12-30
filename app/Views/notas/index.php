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

    <?php if (session('hecha')): ?>
        <div class="nt-aviso nt-deshacer" role="status">Nota hecha.
            <form method="post" action="<?= site_url('notas/' . session('hecha') . '/hecha') ?>"><?= csrf_field() ?><button class="fv-gbtn">Deshacer</button></form>
        </div>
    <?php endif; ?>

    <?php if ($lista === 'activas' && ! $sola): ?>
        <form class="nt-alta" method="post" action="<?= site_url('notas/crear') ?>">
            <?= csrf_field() ?>
            <textarea class="fv-input nt-area" name="texto" rows="2" required placeholder="Apunta lo que sea…" aria-label="Nota nueva"></textarea>
            <button class="fv-btn fv-btn-pri">Guardar</button>
        </form>
    <?php endif; ?>

    <?php if (! $sola): ?>
    <form class="nt-busca" method="get" action="<?= site_url('notas') ?>" role="search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input class="fv-input" type="search" name="q" value="<?= esc($q, 'attr') ?>" placeholder="Buscar en todas las notas" aria-label="Buscar en todas las notas" autocomplete="off">
    </form>
    <?php endif; ?>

    <div class="nt-res" id="nt-res">
    <?php if (! $sola): ?>
        <?php if ($q !== ''): ?>
            <?php $total = $pager->getTotal(); ?>
            <div class="nt-cuenta"><span role="status"><?= $total === 0 ? 'Ninguna nota' : ($total === 1 ? '1 nota' : $total . ' notas') ?> con «<?= esc($q) ?>»</span><a class="fv-gbtn" href="<?= site_url('notas') ?>"><i class="bi bi-x-lg"></i>Quitar búsqueda</a></div>
        <?php else: ?>
            <nav class="rc-nav" aria-label="Qué notas ver">
                <a href="<?= site_url('notas') ?>" class="<?= $lista === 'activas' ? 'on' : '' ?>">Notas <small><?= $nActivas ?></small></a>
                <?php if ($conEstados): ?><a href="<?= site_url('notas') ?>?ver=hechas" class="<?= $lista === 'hechas' ? 'on' : '' ?>">Hechas <small><?= $nHechas ?></small></a><?php endif; ?>
                <a href="<?= site_url('notas') ?>?ver=archivadas" class="<?= $lista === 'archivadas' ? 'on' : '' ?>">Archivadas <small><?= $nArchivo ?></small></a>
            </nav>
        <?php endif; ?>
        <?php if ($etiquetas): ?>
            <nav class="nt-etiquetas" aria-label="Etiquetas">
                <?php foreach ($etiquetas as $e): ?><?php $on = mb_strtolower($q) === $e; ?><a href="<?= site_url('notas') . ($on ? '' : '?q=' . rawurlencode($e)) ?>" class="<?= $on ? 'on' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= esc($e) ?></a><?php endforeach; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (! $notas && $q === ''): ?>
        <p class="rc-vacio"><?= ['hechas' => 'No hay notas hechas.', 'archivadas' => 'No hay notas archivadas.', 'activas' => 'No hay notas. Escribe una arriba o mándale al bot «nota …».'][$lista] ?></p>
    <?php elseif (! $notas): ?>
        <p class="rc-vacio">Prueba con menos palabras o con solo el principio de una.</p>
    <?php endif; ?>

    <?php $grupo = null; ?>
    <?php foreach ($notas as $n): ?>
        <?php
        $titulo    = mb_substr(trim(strtok($n['texto'], "\n")), 0, 255);
        $archivada = $n['archivada_at'] !== null;
        $hecha     = ! empty($n['hecha_at']);
        $fijada    = ! $archivada && ! empty($n['fijada_at']);
        ?>
        <?php if (! $sola && nota_grupo($n) !== $grupo): ?><h2 class="nt-grupo"><?= $grupo = nota_grupo($n) ?></h2><?php endif; ?>
        <article class="fv-panel nt-nota<?= $hecha ? ' hecha' : '' ?>" id="nota-<?= $n['id'] ?>">
            <div class="nt-texto<?= $sola ? '' : ' corta' ?>"><?= nota_html($n['texto'], $terminos) ?></div>
            <div class="nt-pie">
                <span class="nt-fecha"><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?><?php if ($n['chat_id']): ?> · <i class="bi bi-telegram" title="Desde el bot"></i><?php endif; ?><?= $hecha ? ' · Hecha el ' . date('d/m/Y', strtotime($n['hecha_at'])) : ($archivada ? ' · Archivada' : '') ?></span>
                <button type="button" class="fv-gbtn nt-mas" aria-expanded="false" hidden>Ver entera</button>
                <?php if ($n['tarea_id']): ?><a class="fv-gbtn" href="<?= site_url('tareas/' . $n['tarea_id']) ?>"><i class="bi bi-check2-square"></i>En Tareas</a><?php endif; ?>
                <?php if ($n['task_id']): ?><a class="fv-gbtn" href="<?= site_url('journal/edit/' . $n['task_id']) ?>"><i class="bi bi-journal-check"></i>En Journal</a><?php endif; ?>
                <?php if ($conEstados && ($hecha || ! $archivada)): ?>
                    <form method="post" action="<?= site_url("notas/{$n['id']}/hecha") ?>"><?= csrf_field() ?>
                        <button class="fv-gbtn"><i class="bi bi-<?= $hecha ? 'arrow-counterclockwise' : 'check-lg' ?>"></i><?= $hecha ? 'No está hecha' : 'Hecha' ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($conEstados && ! $archivada): ?>
                    <form method="post" action="<?= site_url("notas/{$n['id']}/fijar") ?>"><?= csrf_field() ?>
                        <button class="fv-gbtn nt-pin<?= $fijada ? ' on' : '' ?>" title="<?= $fijada ? 'Quitar de arriba' : 'Fijar arriba' ?>" aria-label="<?= $fijada ? 'Quitar de arriba' : 'Fijar arriba' ?>"><i class="bi bi-pin-angle<?= $fijada ? '-fill' : '' ?>"></i></button>
                    </form>
                <?php endif; ?>
                <button type="button" class="fv-gbtn" data-rel="nota:<?= $n['id'] ?>" title="Relacionado" aria-label="Relacionado con esta nota"><i class="bi bi-magic"></i></button>
                <div class="dropdown">
                    <button type="button" class="fv-gbtn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más acciones"><i class="bi bi-three-dots"></i></button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <button type="button" class="dropdown-item" data-abre="editar-<?= $n['id'] ?>"><i class="bi bi-pencil"></i>Editar</button>
                        <?php if (! $n['tarea_id']): ?><button type="button" class="dropdown-item" data-abre="tarea-<?= $n['id'] ?>"><i class="bi bi-check2-square"></i>Pasar a tarea</button><?php endif; ?>
                        <?php if (! $n['task_id']): ?><button type="button" class="dropdown-item" data-abre="journal-<?= $n['id'] ?>"><i class="bi bi-journal-plus"></i>Pasar a Journal</button><?php endif; ?>
                        <?php if (! $hecha): ?><form method="post" action="<?= site_url("notas/{$n['id']}/archivar") ?>"><?= csrf_field() ?>
                            <button class="dropdown-item"><i class="bi bi-<?= $archivada ? 'arrow-counterclockwise' : 'archive' ?>"></i><?= $archivada ? 'Recuperar' : 'Archivar' ?></button>
                        </form><?php endif; ?>
                        <form method="post" action="<?= site_url("notas/{$n['id']}/borrar") ?>" onsubmit="return confirm('<?= $archivada && ! $hecha ? '¿Borrar esta nota del todo? No se puede recuperar.' : '¿Borrar esta nota? Quedará en Archivadas.' ?>')"><?= csrf_field() ?>
                            <?php if ($archivada && ! $hecha): ?><input type="hidden" name="definitivo" value="1"><?php endif; ?>
                            <button class="dropdown-item peligro"><i class="bi bi-trash"></i><?= $archivada && ! $hecha ? 'Borrar del todo' : 'Borrar' ?></button>
                        </form>
                    </div>
                </div>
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
</div>

<script>
(function () {
    var res = document.getElementById('nt-res'), form = document.querySelector('.nt-busca');

    // Recorta las largas; si lo buscado queda fuera del recorte, la nota sale abierta
    function abrirTexto(nota, abierta) {
        nota.querySelector('.nt-texto').classList.toggle('corta', !abierta);
        var b = nota.querySelector('.nt-mas');
        b.textContent = abierta ? 'Ver menos' : 'Ver entera';
        b.setAttribute('aria-expanded', String(abierta));
    }
    function preparar() {
        res.querySelectorAll('.nt-texto.corta').forEach(function (t) {
            if (t.scrollHeight <= t.clientHeight + 2) return;
            var nota = t.closest('.nt-nota'), fin = t.getBoundingClientRect().bottom;
            nota.querySelector('.nt-mas').hidden = false;
            var fuera = Array.prototype.some.call(t.querySelectorAll('mark'), function (m) { return m.getBoundingClientRect().bottom > fin + 2; });
            if (fuera) abrirTexto(nota, true);
        });
    }
    preparar();

    res.addEventListener('click', function (e) {
        var mas = e.target.closest('.nt-mas');
        if (mas) return abrirTexto(mas.closest('.nt-nota'), mas.getAttribute('aria-expanded') !== 'true');
        var b = e.target.closest('[data-abre]');
        if (!b) return;
        var f = document.getElementById(b.dataset.abre), abrir = f.hidden;
        b.closest('.nt-nota').querySelectorAll('.nt-form').forEach(function (o) { o.hidden = true; });
        f.hidden = !abrir;
        if (abrir) f.querySelector('input:not([type=hidden]), textarea').focus();
    });

    if (!form) return;
    var campo = form.elements.q, espera, enCurso, ultima = campo.value.trim();
    function buscar() {
        clearTimeout(espera);
        var q = campo.value.trim();
        if (q === ultima) return;
        ultima = q;
        if (enCurso) enCurso.abort();
        var yo = enCurso = new AbortController(), url = form.action + (q ? '?q=' + encodeURIComponent(q) : '');
        res.setAttribute('aria-busy', 'true');
        fetch(url, { signal: yo.signal, credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) throw new Error(r.status);
            return r.text();
        }).then(function (html) {
            var nuevo = new DOMParser().parseFromString(html, 'text/html').getElementById('nt-res');
            if (!nuevo) throw new Error('sin resultados');
            res.innerHTML = nuevo.innerHTML;
            res.removeAttribute('aria-busy');
            history.replaceState(null, '', url); // al archivar o editar se vuelve a esta búsqueda
            preparar();
        }).catch(function (e) {
            if (e.name !== 'AbortError') location.href = url;
        });
    }
    campo.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(buscar, 250); });
    form.addEventListener('submit', function (e) { e.preventDefault(); buscar(); });
})();
</script>
<?= $this->endSection() ?>
