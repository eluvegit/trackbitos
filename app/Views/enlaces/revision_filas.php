<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/**
 * Enlaces — «Sin título › Por filas»: confirmar lo que la IA ya ha puesto.
 * Lo propuesto ya está en uso; aquí: ★ estrellas (se guardan al tocar, sin
 * aceptar la fila), ✓ aceptar tal cual (un toque), ✎ cambiar
 * solo el título (modal), ⚙ editar esa fila (modal: título, categorías,
 * etiquetas) o «Fuera» (archivar, con deshacer).
 *
 * @var bool  $sinMigrar
 * @var array $filas  id, titulo, url, fecha, certeza, cats [id => nombre], tags [nombre], info
 * @var string $certeza filtro ('' = todas)
 * @var array $cuentas [alta|media|baja|'' => n]
 * @var int   $total, $pagina, $paginas, $sinNada
 * @var array $categorias, $faltan
 */
helper('enlaces');
$pill = static fn (string $c, string $texto, int $n, string $actual) =>
    '<a class="en-chip' . ($c === $actual ? ' on' : '') . '" href="' . site_url('enlaces/revision/filas') . ($c !== '' ? '?certeza=' . $c : '') . '">' . $texto . ' <small>' . $n . '</small></a>';
$certezas = ['alta' => 'Claras', 'media' => 'Se intuyen', 'baja' => 'Dudosas'];
?>
<div class="fv rc">
    <?= view('enlaces/_cabecera', [
        'activa'   => 'revision',
        'migas'    => ['Sin título' => site_url('enlaces/revision'), 'Por filas' => null],
        'titulo'   => 'Confirmar lo que puso la IA',
        'sub'      => '<span>Ya se usan en todas partes. Acepta de un toque los que estén bien y corrige el resto.</span>',
        'acciones' => '<a class="fv-btn" href="' . site_url('enlaces/revision/item') . '"><i class="bi bi-card-text"></i>De uno en uno</a>',
    ]) ?>

    <?php if ($sinMigrar): ?>
        <div class="fv-flash fv-flash-err"><i class="bi bi-exclamation-triangle"></i>Falta pasar la migración: <code>php spark migrate</code>.</div>
    <?php else: ?>
        <?= view('enlaces/_preparar', ['faltan' => $faltan]) ?>

        <div class="en-filas-barra">
            <div class="en-chips" style="display:flex">
                <?= $pill('', 'Todas', $total, $certeza) ?>
                <?php foreach ($certezas as $c => $t): if (!$cuentas[$c] && $certeza !== $c) continue; ?>
                    <?= $pill($c, $t, (int) $cuentas[$c], $certeza) ?>
                <?php endforeach; ?>
            </div>
            <?php if ($filas): ?>
                <button type="button" class="fv-btn" id="enfTodas"><i class="bi bi-check2-all"></i>Aceptar las <span id="enfTodasN"><?= count($filas) ?></span> de esta página</button>
            <?php endif; ?>
        </div>

        <?php if (!$filas): ?>
            <div class="fv-panel en-rep-vacio">
                <div class="emoji">🎉</div>
                <div><?= $total ? 'Nada en este filtro.' : 'No queda nada por confirmar.' ?></div>
                <?php if ($sinNada): ?><div class="t3" style="font-size:13px"><?= $sinNada ?> siguen sin título: se están preparando o la IA no supo qué poner. <a href="<?= site_url('enlaces/revision/item') ?>">Míralos de uno en uno</a>.</div><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="en-filas" id="enFilas">
                <?php foreach ($filas as $f): $dom = enl_dominio($f['url']); ?>
                    <div class="en-fila" data-id="<?= (int) $f['id'] ?>" data-titulo="<?= esc($f['titulo'], 'attr') ?>"
                         data-cats="<?= esc(json_encode(array_keys($f['cats'])), 'attr') ?>" data-tags="<?= esc(implode(', ', $f['tags']), 'attr') ?>">
                        <?= enl_mini($f['info'], $f['url']) ?: '<a class="en-mini en-mini-vacia" href="' . esc($f['url'], 'attr') . '" target="_blank" rel="noopener" tabindex="-1"><img src="https://www.google.com/s2/favicons?domain=' . urlencode($dom) . '&sz=64" alt="" loading="lazy"></a>' ?>
                        <div class="en-fila-cuerpo">
                            <a class="en-fila-t" href="<?= esc($f['url'], 'attr') ?>" target="_blank" rel="noopener"><?= esc($f['titulo']) ?></a>
                            <div class="rc-meta en-meta">
                                <?php if ($f['certeza'] === 'baja'): ?><span class="en-cert baja" title="La IA tenía poco que leer">Dudosa</span><?php elseif ($f['certeza'] === 'media'): ?><span class="en-cert media">Se intuye</span><?php endif; ?>
                                <?php if ($dom): ?><span class="en-dominio"><?= esc($dom) ?></span><?php endif; ?>
                                <?php if (!empty($f['info']['autor'])): ?><span class="en-autor"><?= esc($f['info']['autor']) ?></span><?php endif; ?>
                                <span><?= esc(enl_hace($f['fecha'])) ?></span>
                            </div>
                            <div class="en-fila-chips">
                                <?php foreach ($f['cats'] as $c): ?><span class="en-fila-cat"><i class="bi bi-folder2"></i><?= esc($c) ?></span><?php endforeach; ?>
                                <?php foreach ($f['tags'] as $t): ?><span class="en-fila-tag">#<?= esc($t) ?></span><?php endforeach; ?>
                                <?php if (!$f['cats'] && !$f['tags']): ?><span class="t3" style="font-size:12px">Sin categoría ni etiquetas</span><?php endif; ?>
                            </div>
                        </div>
                        <div class="en-fila-acc">
                            <?php $rel = (int) ($f['relevancia'] ?? 0); ?>
                            <div class="en-estrellas en-fila-est" data-rel="<?= $rel ?>" title="Estrellas: se guardan al tocar (otra vez la misma = quitar)">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <button type="button" class="en-estrella<?= $i <= $rel ? ' on' : '' ?>" data-v="<?= $i ?>" aria-label="<?= $i ?> estrellas">★</button>
                                <?php endfor; ?>
                            </div>
                            <button type="button" class="fv-btn fv-btn-pri" data-enf="aceptar" title="Aceptar tal cual"><i class="bi bi-check-lg"></i><span>Aceptar</span></button>
                            <button type="button" class="fv-ibtn" data-enf="titulo" title="Cambiar el título"><i class="bi bi-pencil"></i></button>
                            <button type="button" class="fv-ibtn" data-enf="editar" title="Editar título, categorías y etiquetas"><i class="bi bi-sliders"></i></button>
                            <button type="button" class="fv-ibtn" data-enf="fuera" title="Fuera (se archiva, no se borra)"><i class="bi bi-archive"></i></button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($paginas > 1): $qs = $certeza !== '' ? '&certeza=' . $certeza : ''; ?>
                <div class="en-filas-pag">
                    <?php if ($pagina > 1): ?><a class="fv-btn" href="?p=<?= $pagina - 1 . $qs ?>"><i class="bi bi-chevron-left"></i>Anterior</a><?php endif; ?>
                    <span class="t3">Página <?= $pagina ?> de <?= $paginas ?></span>
                    <?php if ($pagina < $paginas): ?><a class="fv-btn" href="?p=<?= $pagina + 1 . $qs ?>">Siguiente<i class="bi bi-chevron-right"></i></a><?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if (!$sinMigrar): ?>
<dialog class="rc-dialogo" id="enfDlgTitulo">
    <form method="dialog" class="fv">
        <h3>Cambiar el título</h3>
        <a class="t3 en-dlg-url" target="_blank" rel="noopener"></a>
        <input class="fv-input rc-grande" name="titulo" autocomplete="off" required>
        <div class="rc-campo">
            <span>Estrellas <small>(la misma otra vez = quitar)</small></span>
            <div class="en-estrellas en-dlg-est" data-rel="0">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button" class="en-estrella" data-v="<?= $i ?>" aria-label="<?= $i ?> estrellas">★</button>
                <?php endfor; ?>
            </div>
        </div>
        <div class="rc-dialogo-pie">
            <button class="fv-btn" value="no" formnovalidate>Cancelar</button>
            <button type="submit" class="fv-btn fv-btn-pri" value="ok"><i class="bi bi-check-lg"></i>Guardar y aceptar</button>
        </div>
    </form>
</dialog>

<dialog class="rc-dialogo en-dlg-ancho" id="enfDlgEditar">
    <form method="dialog" class="fv">
        <h3>Editar este enlace</h3>
        <a class="t3 en-dlg-url" target="_blank" rel="noopener"></a>
        <label class="rc-campo"><span>Título</span><input class="fv-input" name="titulo" autocomplete="off" required></label>
        <div class="rc-campo">
            <span>Categorías</span>
            <div class="rc-cats">
                <?php foreach ($categorias as $c): ?>
                    <label><input type="checkbox" name="categorias[]" value="<?= (int) $c['id'] ?>"><span><?= esc($c['nombre']) ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <label class="rc-campo"><span>Etiquetas <small>(separadas por comas)</small></span><input class="fv-input" name="etiquetas" autocomplete="off"></label>
        <div class="rc-campo">
            <span>Estrellas <small>(la misma otra vez = quitar)</small></span>
            <div class="en-estrellas en-dlg-est" data-rel="0">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <button type="button" class="en-estrella" data-v="<?= $i ?>" aria-label="<?= $i ?> estrellas">★</button>
                <?php endfor; ?>
            </div>
        </div>
        <div class="rc-dialogo-pie">
            <a class="fv-btn" data-enf-ficha style="margin-right:auto" title="Abrir en la revisión de uno en uno (notas, fecha, estrellas…)"><i class="bi bi-box-arrow-up-right"></i>Ficha completa</a>
            <button class="fv-btn" value="no" formnovalidate>Cancelar</button>
            <button type="submit" class="fv-btn fv-btn-pri" value="ok"><i class="bi bi-check-lg"></i>Guardar y aceptar</button>
        </div>
    </form>
</dialog>

<div class="en-toast" id="enfToast" hidden><span></span><button type="button">Deshacer</button></div>

<script>
(() => {
    const base = '<?= site_url('enlaces/revision') ?>';
    const lista = document.getElementById('enFilas');
    const toast = document.getElementById('enfToast');
    let toastT;

    async function post(ruta, datos) {
        const r = await fetch(base + ruta, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: datos });
        const d = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(d.error || 'No se ha podido guardar.');
        return d;
    }
    const fd = obj => { const f = new FormData(); for (const [k, v] of Object.entries(obj)) [].concat(v).forEach(x => f.append(k, x)); return f; };

    function avisar(texto, deshacer) {
        clearTimeout(toastT);
        toast.firstElementChild.textContent = texto;
        const b = toast.lastElementChild;
        b.hidden = !deshacer;
        b.onclick = deshacer ? () => { toast.hidden = true; deshacer(); } : null;
        toast.hidden = false;
        toastT = setTimeout(() => toast.hidden = true, 6000);
    }

    function quitar(fila) {
        fila.classList.add('saliendo');
        setTimeout(() => {
            fila.hidden = true;
            contar();
        }, 250);
    }
    function contar() {
        const vivas = lista ? lista.querySelectorAll('.en-fila:not([hidden])').length : 0;
        const n = document.getElementById('enfTodasN');
        if (n) n.textContent = vivas;
        if (lista && !vivas) setTimeout(() => location.reload(), toast.hidden ? 300 : 6200); // la siguiente página
    }

    async function aceptar(fila, extra = {}) {
        fila.classList.add('ocupada');
        try {
            await post('/aceptar/' + fila.dataset.id, fd(extra));
            quitar(fila);
        } catch (e) { avisar(e.message); fila.classList.remove('ocupada'); }
    }

    // --- modales
    const dlgT = document.getElementById('enfDlgTitulo'), dlgE = document.getElementById('enfDlgEditar');
    let filaModal = null;
    const pintar = (est, v) => {
        est.dataset.rel = v;
        est.querySelectorAll('.en-estrella').forEach(s => s.classList.toggle('on', Number(s.dataset.v) <= v));
    };
    const relTocada = s => Number(s.dataset.v) === Number(s.parentElement.dataset.rel || 0) ? 0 : Number(s.dataset.v);
    // En los modales las estrellas viajan con «Guardar y aceptar»; Cancelar no las toca
    const estDe = el => el.querySelector('.en-estrellas');
    [dlgT, dlgE].forEach(d => estDe(d).addEventListener('click', e => {
        const s = e.target.closest('.en-estrella');
        if (s) pintar(estDe(d), relTocada(s));
    }));
    const urlDe = f => f.querySelector('.en-fila-t').href;
    function abrirTitulo(f) {
        filaModal = f;
        const a = dlgT.querySelector('.en-dlg-url'); a.href = a.textContent = urlDe(f);
        const i = dlgT.querySelector('[name=titulo]'); i.value = f.dataset.titulo;
        pintar(estDe(dlgT), Number(estDe(f).dataset.rel));
        dlgT.showModal(); i.select();
    }
    function abrirEditar(f) {
        filaModal = f;
        const a = dlgE.querySelector('.en-dlg-url'); a.href = a.textContent = urlDe(f);
        dlgE.querySelector('[name=titulo]').value = f.dataset.titulo;
        dlgE.querySelector('[name=etiquetas]').value = f.dataset.tags;
        pintar(estDe(dlgE), Number(estDe(f).dataset.rel));
        const cats = JSON.parse(f.dataset.cats || '[]').map(String);
        dlgE.querySelectorAll('[name="categorias[]"]').forEach(c => c.checked = cats.includes(c.value));
        dlgE.querySelector('[data-enf-ficha]').href = base + '/item/' + f.dataset.id;
        dlgE.showModal();
    }
    dlgT.addEventListener('close', () => {
        if (dlgT.returnValue !== 'ok' || !filaModal) return;
        aceptar(filaModal, { titulo: dlgT.querySelector('[name=titulo]').value, estrellas: estDe(dlgT).dataset.rel });
    });
    dlgE.addEventListener('close', () => {
        if (dlgE.returnValue !== 'ok' || !filaModal) return;
        aceptar(filaModal, {
            editar: 1,
            titulo: dlgE.querySelector('[name=titulo]').value,
            etiquetas: dlgE.querySelector('[name=etiquetas]').value,
            estrellas: estDe(dlgE).dataset.rel,
            'categorias[]': [...dlgE.querySelectorAll('[name="categorias[]"]:checked')].map(c => c.value),
        });
    });

    // --- estrellas de la fila: se guardan al momento; tocar la que ya está marcada las quita
    lista?.addEventListener('click', async e => {
        const s = e.target.closest('.en-fila-est .en-estrella');
        if (!s) return;
        const est = s.parentElement, fila = s.closest('.en-fila');
        const antes = Number(est.dataset.rel || 0);
        const v = relTocada(s);
        pintar(est, v);
        try {
            await post('/estrellas/' + fila.dataset.id, fd({ v }));
            avisar(v ? '★'.repeat(v) + ' guardadas.' : 'Estrellas quitadas.');
        } catch (err) { pintar(est, antes); avisar(err.message); }
    });

    // --- botones de cada fila
    lista?.addEventListener('click', async e => {
        const b = e.target.closest('[data-enf]');
        if (!b) return;
        const fila = b.closest('.en-fila');
        switch (b.dataset.enf) {
            case 'aceptar': aceptar(fila); break;
            case 'titulo':  abrirTitulo(fila); break;
            case 'editar':  abrirEditar(fila); break;
            case 'fuera':
                try {
                    await post('/fuera/' + fila.dataset.id, fd({}));
                    quitar(fila);
                    avisar('Archivado.', async () => {
                        await post('/desarchivar/' + fila.dataset.id, fd({}));
                        fila.hidden = false; fila.classList.remove('saliendo'); contar();
                    });
                } catch (err) { avisar(err.message); }
                break;
        }
    });

    // --- todas las de la página
    document.getElementById('enfTodas')?.addEventListener('click', async () => {
        const filas = [...lista.querySelectorAll('.en-fila:not([hidden])')];
        if (!filas.length || !confirm(`¿Aceptar tal cual las ${filas.length} de esta página?`)) return;
        try {
            await post('/aceptar-varias', fd({ 'ids[]': filas.map(f => f.dataset.id) }));
            filas.forEach(f => f.classList.add('saliendo'));
            setTimeout(() => location.reload(), 300);
        } catch (e) { avisar(e.message); }
    });

    // Si la lista estaba vacía y la IA va terminando tandas, enseñar que hay nuevas
    document.addEventListener('enl-preparado', e => {
        if (lista || !e.detail.propuestos) return;
        location.reload();
    });
})();
</script>
<?php endif; ?>
<?php $this->endSection(); ?>
