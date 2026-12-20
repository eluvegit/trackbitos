<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/**
 * Enlaces — categorías (estilo fv). Pocas y útiles: cada fila lleva a la
 * búsqueda filtrada por ella.
 *
 * @var array $categorias
 * @var array $conteoPorCategoria
 * @var bool  $conDescripcion  existe la columna (migración pasada)
 */
$conDescripcion = db_connect()->fieldExists('descripcion', 'enlaces_categorias');
usort($categorias, static fn ($a, $b) => [($conteoPorCategoria[$b['id']] ?? 0), $a['nombre']] <=> [($conteoPorCategoria[$a['id']] ?? 0), $b['nombre']]);
$n = count($categorias);
?>
<div class="fv rc estrecho">
    <?= view('enlaces/_cabecera', [
        'activa' => 'categorias',
        'titulo' => 'Categorías',
        'sub'    => '<span>' . $n . ' ' . ($n === 1 ? 'categoría' : 'categorías') . '</span><span class="fv-dot"></span><span>De la más usada a la que menos</span>',
    ]) ?>

    <form class="en-nueva" method="post" action="<?= site_url('enlaces/categorias/guardar') ?>">
        <?= csrf_field() ?>
        <input class="fv-input" name="nombre" placeholder="Nueva categoría…" required maxlength="100" autocomplete="off">
        <button type="submit" class="fv-btn fv-btn-pri"><i class="bi bi-plus-lg"></i>Añadir</button>
    </form>

    <?php if ($conDescripcion): ?>
        <p class="en-cat-ayuda"><i class="bi bi-stars"></i>Cuéntale a la IA qué va en cada categoría. Además de esto, aprende de los enlaces que tú ya has puesto en ella.</p>
    <?php else: ?>
        <p class="en-cat-ayuda"><i class="bi bi-exclamation-triangle"></i>Para escribir qué va en cada categoría falta la migración: ejecuta <code>php spark migrate</code> en el servidor.</p>
    <?php endif; ?>

    <?php if ($categorias): ?>
        <div class="en-gest">
            <?php foreach ($categorias as $c): ?>
                <?php $t = (int) ($conteoPorCategoria[$c['id']] ?? 0); ?>
                <div class="en-g en-cat-g" style="grid-template-columns:30px minmax(0,1fr) auto auto">
                    <span class="rc-ico" style="color:hsl(<?= crc32($c['nombre']) % 360 ?> 70% 72%)"><i class="bi bi-hash"></i></span>
                    <div class="en-cat-nd">
                        <a class="n" href="<?= site_url('enlaces') . '?cats%5B%5D=' . (int) $c['id'] ?>" title="Ver sus enlaces"><?= esc($c['nombre']) ?></a>
                        <?php if ($conDescripcion): ?>
                            <textarea class="en-cat-desc" rows="1" maxlength="1000" data-id="<?= (int) $c['id'] ?>" placeholder="+ Qué va aquí (lo lee la IA)" spellcheck="false"><?= esc((string) ($c['descripcion'] ?? '')) ?></textarea><span class="en-cat-est"></span>
                        <?php endif; ?>
                    </div>
                    <span class="c<?= $t ? '' : ' cero' ?>"><?= $t ?></span>
                    <a class="fv-ibtn en-borrar" href="<?= site_url('enlaces/categorias/borrar/' . (int) $c['id']) ?>" onclick="return confirm('¿Borrar la categoría «<?= esc($c['nombre'], 'js') ?>»?<?= $t ? ' Los ' . $t . ' enlaces se quedan, solo sin esta categoría.' : '' ?>');" title="Borrar"><i class="bi bi-trash"></i></a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="fv-panel rc-vacio">Todavía no hay categorías.</div>
    <?php endif; ?>
</div>
<?php if ($conDescripcion): ?>
<style>
.en-cat-ayuda { display: flex; gap: 8px; align-items: baseline; font-size: 13px; color: var(--fv-text-3); margin: 0 0 10px; }
.en-gest .en-cat-g { align-items: start; }
.en-gest .en-cat-g > .rc-ico { margin-top: 3px; }
.en-gest .en-cat-g > .c, .en-gest .en-cat-g > .en-borrar { margin-top: 6px; }
.en-cat-nd { display: flex; flex-direction: column; gap: 1px; min-width: 0; padding: 5px 0; }
.en-cat-nd .n { align-self: flex-start; max-width: 100%; }
.en-cat-desc { display: block; box-sizing: border-box; width: 100%; min-height: 0; height: 22px; resize: none; overflow: hidden; border: 1px solid transparent; border-radius: 6px; background: transparent; color: var(--fv-text-2); font: inherit; font-size: 12.5px; line-height: 18px; padding: 1px 6px; margin: 0 0 0 -7px; box-shadow: none; transition: border-color .15s, background .15s; }
.en-cat-desc::placeholder { color: var(--fv-text-3); opacity: .55; font-style: italic; }
.en-cat-desc:hover { background: var(--fv-hover); }
.en-cat-desc:focus { outline: none; border-color: var(--fv-accent); background: var(--fv-inset); color: var(--fv-text); }
.en-cat-desc.ok { border-color: var(--fv-ok); }
.en-cat-desc.mal { border-color: var(--fv-bad); }
.en-cat-est { font-size: 11.5px; color: var(--fv-text-3); min-height: 0; }
.en-cat-est:empty { display: none; }
.en-cat-est.ok { color: var(--fv-ok); }
.en-cat-est.mal { color: var(--fv-bad); }
</style>
<script>
(() => {
    const URL_G = '<?= site_url('enlaces/categorias/descripcion') ?>/';
    const BORR  = 'enl-cat-desc-';   // borrador en el navegador: nunca se pierde lo escrito
    const crecer = t => { t.style.height = '0'; t.style.height = (t.scrollHeight + 2) + 'px'; };
    const estado = (t, clase, texto) => {
        const e = t.nextElementSibling;
        t.classList.remove('ok', 'mal');
        if (clase) t.classList.add(clase);
        e.className = 'en-cat-est' + (clase ? ' ' + clase : '');
        e.textContent = texto || '';
    };
    const guardar = async (t) => {
        clearTimeout(t._tm);
        const valor = t.value;
        if (valor === t.dataset.guardado) return;
        estado(t, '', 'Guardando…');
        try {
            const r = await fetch(URL_G + t.dataset.id, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                body: new URLSearchParams({ descripcion: valor }),
                credentials: 'same-origin',
            });
            let j = null;
            try { j = await r.json(); } catch (e) {}
            if (!r.ok || !j || j.ok !== true) {
                throw new Error(j && j.error ? j.error
                    : r.redirected || (r.ok && !j) ? 'la sesión ha caducado: recarga la página (lo escrito se conserva)'
                    : 'error ' + r.status + (r.status === 404 ? ' (¿falta subir Routes.php y Controllers/Enlaces.php?)' : ''));
            }
            t.dataset.guardado = valor;
            if (t.value === valor) localStorage.removeItem(BORR + t.dataset.id);
            estado(t, 'ok', 'Guardado');
            setTimeout(() => { if (t.classList.contains('ok')) estado(t, '', ''); }, 1500);
        } catch (e) {
            estado(t, 'mal', 'No se ha guardado: ' + e.message);
        }
    };
    document.querySelectorAll('.en-cat-desc').forEach(t => {
        t.dataset.guardado = t.value;
        const b = localStorage.getItem(BORR + t.dataset.id);
        if (b !== null && b !== t.value) {
            t.value = b;   // había algo escrito sin guardar
            estado(t, 'mal', 'Recuperado lo que escribiste sin guardar. Guardando…');
            guardar(t);
        }
        crecer(t);
        t.addEventListener('input', () => {
            crecer(t);
            localStorage.setItem(BORR + t.dataset.id, t.value);
            estado(t, '', 'Sin guardar…');
            clearTimeout(t._tm);
            t._tm = setTimeout(() => guardar(t), 900);
        });
        t.addEventListener('blur', () => guardar(t));
    });
    window.addEventListener('beforeunload', (ev) => {
        const pend = [...document.querySelectorAll('.en-cat-desc')].filter(t => t.value !== t.dataset.guardado);
        pend.forEach(t => navigator.sendBeacon && navigator.sendBeacon(URL_G + t.dataset.id, new URLSearchParams({ descripcion: t.value })));
        if (pend.length) { ev.preventDefault(); ev.returnValue = ''; }
    });
})();
</script>
<?php endif; ?>
<?php $this->endSection(); ?>
