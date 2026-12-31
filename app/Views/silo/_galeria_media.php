<?php
/** Galería de copias web de la pieza (SiloMedia). Variables: $media, $ubicaciones. */
$nVideos = count(array_filter($media, static fn ($m) => $m['video']));
$nFotos  = count($media) - $nVideos;
$maestro = null;
foreach ($ubicaciones as $u) {
    if ((int) $u['copia'] === 1) {
        $maestro = $u;
        break;
    }
}
$partes = [];
if ($nFotos) {
    $partes[] = $nFotos . ($nFotos === 1 ? ' foto' : ' fotos');
}
if ($nVideos) {
    $partes[] = $nVideos . ($nVideos === 1 ? ' vídeo' : ' vídeos');
}
?>
<style>
.sm-filtros { display: flex; gap: .4rem; align-items: center; margin-bottom: .6rem; flex-wrap: wrap; }
.sm-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px; }
@media (max-width: 575px) { .sm-rejilla { grid-template-columns: repeat(3, 1fr); gap: 3px; } }
.sm-item { position: relative; aspect-ratio: 1; padding: 0; border: 0; background: #20242a; border-radius: 6px; overflow: hidden; cursor: pointer; }
.sm-item:focus-visible { outline: 3px solid #4c9aff; outline-offset: 2px; }
.sm-item img, .sm-item video { width: 100%; height: 100%; object-fit: cover; display: block; pointer-events: none; }
.sm-play { position: absolute; inset: 0; margin: auto; width: 2.4rem; height: 2.4rem; border-radius: 50%; background: rgba(0,0,0,.6); color: #fff; display: grid; place-items: center; font-size: 1.4rem; }
.sm-etiqueta { position: absolute; left: 6px; bottom: 6px; background: rgba(0,0,0,.75); color: #fff; font-size: .72rem; font-weight: 600; padding: .1rem .45rem; border-radius: 4px; }
.sm-visor { width: 100vw; height: 100dvh; max-width: none; max-height: none; border: 0; padding: 0; background: #000; color: #fff; }
.sm-visor[open] { display: flex; flex-direction: column; }
.sm-barra { display: flex; align-items: center; gap: .5rem; padding: .5rem .75rem; flex-wrap: wrap; }
.sm-nombre { flex: 1 1 8rem; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .9rem; }
.sm-escena { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; }
.sm-escena img, .sm-escena video { width: 100%; height: 100%; object-fit: contain; }
.sm-pie { padding: .4rem .75rem; font-size: .8rem; color: #c3c8ce; }
</style>

<div class="sm-filtros" id="smFiltros">
    <span class="text-muted small me-1"><?= esc(implode(' y ', $partes)) ?></span>
    <?php if ($nFotos && $nVideos): ?>
        <button type="button" class="btn btn-sm btn-secondary" data-ver="todo">Todo</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-ver="foto">Fotos</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-ver="video">Vídeos</button>
    <?php endif; ?>
</div>
<div class="sm-rejilla" id="smRejilla"></div>
<div id="smFin" style="height: 1px"></div>

<dialog class="sm-visor" id="smVisor" aria-label="Visor">
    <div class="sm-barra">
        <span class="sm-nombre" id="smNombre"></span>
        <button type="button" class="btn btn-sm btn-light" id="smCompleto" hidden></button>
        <button type="button" class="btn btn-sm btn-outline-light" id="smAnt" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
        <button type="button" class="btn btn-sm btn-outline-light" id="smSig" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
        <button type="button" class="btn btn-sm btn-outline-light" id="smCerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
    </div>
    <div class="sm-escena" id="smEscena"></div>
    <div class="sm-pie" id="smPie"></div>
</dialog>

<script>
(() => {
    const TODO = <?= json_encode($media, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const BASE = <?= json_encode(site_url('silo/media/'), JSON_HEX_TAG) ?>.replace(/\/?$/, '/');
    const ORIGINAL = <?= json_encode($maestro ? trim(($maestro['unidad_etiqueta'] ?? '') . ' · ' . $maestro['ruta_relativa'], ' ·') : '', JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    const LOTE = 60;
    const $ = id => document.getElementById(id);
    const rejilla = $('smRejilla'), visor = $('smVisor'), escena = $('smEscena');
    let lista = TODO, puestos = 0, actual = 0, completo = false;
    const url = (m, resumen) => BASE + m.id + (resumen ? '?resumen=1' : '');
    const peso = b => b >= 1e9 ? (b / 1e9).toFixed(1).replace('.', ',') + ' GB' : Math.max(1, Math.round(b / 1e6)) + ' MB';

    // Portada de vídeo: un fotograma, y solo cuando entra en pantalla.
    const portadas = new IntersectionObserver(es => es.forEach(e => {
        if (!e.isIntersecting) return;
        portadas.unobserve(e.target);
        e.target.src = e.target.dataset.src;
    }), { rootMargin: '200px' });

    function pintar() {
        const trozo = document.createDocumentFragment();
        lista.slice(puestos, puestos + LOTE).forEach((m, k) => {
            const i = puestos + k, b = document.createElement('button');
            b.type = 'button'; b.className = 'sm-item'; b.title = m.nombre;
            b.setAttribute('aria-label', (m.video ? 'Ver vídeo ' : 'Ver foto ') + m.nombre);
            if (m.video) {
                const v = document.createElement('video');
                v.muted = true; v.playsInline = true; v.preload = 'metadata';
                v.dataset.src = url(m, m.resumen) + '#t=1';
                portadas.observe(v);
                b.append(v);
                b.insertAdjacentHTML('beforeend', '<span class="sm-play"><i class="bi bi-play-fill"></i></span>' + (m.resumen ? '<span class="sm-etiqueta">Resumen</span>' : ''));
            } else {
                const im = document.createElement('img');
                im.loading = 'lazy'; im.decoding = 'async'; im.alt = ''; im.src = url(m);
                b.append(im);
            }
            b.addEventListener('click', () => abrir(i));
            trozo.append(b);
        });
        puestos = Math.min(lista.length, puestos + LOTE);
        rejilla.append(trozo);
    }
    const fin = new IntersectionObserver(es => {
        if (!es[0].isIntersecting || puestos >= lista.length) return;
        pintar();
        fin.unobserve($('smFin')); fin.observe($('smFin'));   // por si aún cabe otro lote
    }, { rootMargin: '600px' });

    function vaciar() {
        const v = escena.querySelector('video');
        if (v) { v.pause(); v.removeAttribute('src'); v.load(); }
        escena.replaceChildren();
    }
    function mostrar() {
        const m = lista[actual];
        vaciar();
        $('smNombre').textContent = `${actual + 1} / ${lista.length} · ${m.nombre}`;
        const b = $('smCompleto'), corto = m.resumen && !completo;
        b.hidden = !m.resumen;
        b.textContent = corto ? `Ver completo (${peso(m.bytes)})` : 'Ver resumen';
        $('smPie').textContent = (corto ? 'Es un resumen de 1 minuto. ' : '') + (ORIGINAL ? 'Original en ' + ORIGINAL : '');
        const el = document.createElement(m.video ? 'video' : 'img');
        if (m.video) { el.controls = true; el.autoplay = true; el.playsInline = true; } else { el.alt = m.nombre; }
        el.src = url(m, corto);
        escena.append(el);
        const s = lista[actual + 1];
        if (s && !s.video) new Image().src = url(s);
    }
    function abrir(i) { actual = i; completo = false; if (!visor.open) visor.showModal(); mostrar(); }
    const mover = d => abrir((actual + d + lista.length) % lista.length);

    $('smAnt').onclick = () => mover(-1);
    $('smSig').onclick = () => mover(1);
    $('smCerrar').onclick = () => visor.close();
    $('smCompleto').onclick = () => { completo = !completo; mostrar(); };
    visor.addEventListener('close', vaciar);
    visor.addEventListener('keydown', e => {
        if (e.target.tagName === 'VIDEO') return;   // ahí las flechas avanzan el vídeo
        if (e.key === 'ArrowLeft') mover(-1);
        if (e.key === 'ArrowRight') mover(1);
    });
    let x0 = null;
    escena.addEventListener('touchstart', e => { x0 = e.touches.length === 1 && e.target.tagName !== 'VIDEO' ? e.touches[0].clientX : null; }, { passive: true });
    escena.addEventListener('touchend', e => {
        if (x0 === null) return;
        const d = e.changedTouches[0].clientX - x0; x0 = null;
        if (Math.abs(d) > 50) mover(d < 0 ? 1 : -1);
    });
    $('smFiltros').addEventListener('click', e => {
        const b = e.target.closest('[data-ver]');
        if (!b) return;
        $('smFiltros').querySelectorAll('[data-ver]').forEach(x => {
            x.classList.toggle('btn-secondary', x === b); x.classList.toggle('btn-outline-secondary', x !== b);
        });
        lista = TODO.filter(m => b.dataset.ver === 'todo' || m.video === (b.dataset.ver === 'video'));
        puestos = 0; rejilla.replaceChildren(); pintar();
    });
    pintar();
    fin.observe($('smFin'));
})();
</script>
