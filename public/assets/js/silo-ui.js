/* Piezas comunes de la galería de Silo (ficha de carpeta y «Recuerdos»). */
window.SiloUI = (() => {
    const mayus = s => s.charAt(0).toUpperCase() + s.slice(1);
    const icono = n => `<i class="bi bi-${n}" aria-hidden="true"></i>`;
    const num = (n, d) => n.toFixed(d).replace('.', ',');
    const peso = b => b >= 1e12 ? num(b / 1e12, 1) + ' TB' : b >= 1e10 ? Math.round(b / 1e9) + ' GB' : b >= 1e9 ? num(b / 1e9, 1) + ' GB' : b >= 1e6 ? Math.round(b / 1e6) + ' MB' : Math.max(1, Math.round(b / 1e3)) + ' KB';
    const el = (tag, clase, texto) => { const e = document.createElement(tag); if (clase) e.className = clase; if (texto !== undefined) e.textContent = texto; return e; };

    // Se pide lo que se acerca a la pantalla y se cancela lo que se va sin haber
    // cargado: al pasar rápido, lo que se está mirando no hace cola detrás.
    const cargada = e => e.tagName === 'IMG' ? e.complete && e.naturalWidth : e.readyState >= 2;
    const cerca = new IntersectionObserver(es => es.forEach(({ target: e, isIntersecting: si }) => {
        if (si) {
            if (!e.getAttribute('src')) e.src = e.dataset.src;
        } else if (e.getAttribute('src') && !cargada(e)) {
            e.removeAttribute('src');
            if (e.load) e.load();
        }
    }), { rootMargin: '400px' });
    const observar = caja => caja.querySelectorAll('[data-src]').forEach(e => cerca.observe(e));

    /** Si falla (el servidor no da abasto), lo vuelve a pedir hasta 4 veces, cada vez más tarde. */
    function reintentar(e, src) {
        let n = 0;
        e.addEventListener('error', () => {
            if (!e.getAttribute('src') || n >= 4) return;
            e.removeAttribute('src');
            setTimeout(() => {
                if (!e.isConnected || e.getAttribute('src')) return;
                const r = e.getBoundingClientRect();
                // Lejos de la pantalla no se pide: ya lo hará el observador al acercarse.
                if (r.bottom > -400 && r.top < innerHeight + 400) e.src = src;
            }, 700 * 2 ** n++ + Math.random() * 500);
        });
        return e;
    }

    /** Foto, o fotograma de un vídeo, que se carga al acercarse. El fotograma no es del principio: suele ser negro o un rótulo. */
    function imagen(src, video, dura = 0) {
        const e = el(video ? 'video' : 'img');
        if (video) { e.muted = true; e.playsInline = true; e.preload = 'metadata'; e.tabIndex = -1; e.dataset.src = src + '#t=' + (Math.min(dura * .3, 20) || 1).toFixed(1); }
        else { e.decoding = 'async'; e.alt = ''; e.dataset.src = src; }
        return reintentar(e, e.dataset.src);
    }

    /** Línea de puntos pegada arriba. poner([{ s: sección, t: texto }]). */
    function linea(nav) {
        let puntos = [], marcado = -1, pend = false;
        function marcar() {
            if (nav.hidden) return;
            const cab = parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0;   // alto de la cabecera fija
            nav.classList.toggle('pegada', nav.getBoundingClientRect().top <= cab + .5);
            let d = 0;
            puntos.forEach((p, i) => { if (p.s.getBoundingClientRect().top < 140 + cab) d = i; });
            const u = puntos.length - 1;
            if (scrollY > 0 && innerHeight + scrollY >= document.documentElement.scrollHeight - 4 && puntos[u].s.getBoundingClientRect().top < innerHeight / 2) d = u;
            if (d === marcado) return;
            marcado = d;
            [...nav.children].forEach((b, i) => { b.classList.toggle('pasado', i <= d); i === d ? b.setAttribute('aria-current', 'true') : b.removeAttribute('aria-current'); });
            const b = nav.children[d];
            nav.scrollTo({ left: b.offsetLeft - (nav.clientWidth - b.offsetWidth) / 2, behavior: 'smooth' });
        }
        addEventListener('scroll', () => { if (!pend) { pend = true; requestAnimationFrame(() => { pend = false; marcar(); }); } }, { passive: true });
        nav.addEventListener('click', e => { const b = e.target.closest('[data-d]'); if (b) puntos[b.dataset.d].s.scrollIntoView({ behavior: 'instant' }); });
        return {
            poner(p) {
                puntos = p; marcado = -1;
                nav.hidden = p.length < 2;
                nav.replaceChildren(...p.map((x, i) => { const b = el('button'); b.type = 'button'; b.dataset.d = i; b.append(el('i'), x.t); return b; }));
                marcar();
            },
            seccion: () => marcado > 0 ? puntos[marcado].s : null,
        };
    }

    /** El resplandor del fondo sale de las propias fotos: las de color más vivo. */
    function resplandor(caja, colores) {
        const vivo = c => { const v = [1, 3, 5].map(i => parseInt(c.slice(i, i + 2), 16)); return Math.max(...v) - Math.min(...v); };
        const l = [...new Set(colores.filter(Boolean))].sort((a, b) => vivo(b) - vivo(a));
        if (!l.length) return;
        caja.style.setProperty('--sg-luz', l[0]);
        caja.style.setProperty('--sg-luz2', l[Math.min(l.length - 1, Math.ceil(l.length / 4))]);
    }

    /** Botones excluyentes: marca el pulsado y avisa. */
    function grupo(caja, attr, fn) {
        caja?.addEventListener('click', e => {
            const b = e.target.closest(`[data-${attr}]`);
            if (!b) return;
            caja.querySelectorAll(`[data-${attr}]`).forEach(x => x.setAttribute('aria-pressed', x === b));
            fn(b.dataset[attr]);
        });
    }

    /** Flechas para mover con ratón una tira que se sale de ancho (con el dedo ya se arrastra). */
    function flechas(tira) {
        if (!tira) return;
        const caja = el('div', 'sg-desl');
        tira.replaceWith(caja);
        caja.append(tira);
        const [ant, sig] = [['chevron-left', 'Ver anteriores', -1], ['chevron-right', 'Ver más', 1]].map(([ic, texto, d]) => {
            const b = el('button', 'sg-red ' + (d < 0 ? 'izq' : 'der'));
            b.type = 'button'; b.title = texto; b.setAttribute('aria-label', texto); b.innerHTML = icono(ic);
            b.onclick = () => tira.scrollBy({ left: d * tira.clientWidth * .8, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
            caja.append(b);
            return b;
        });
        const ver = () => {
            ant.hidden = tira.hidden || tira.scrollLeft < 4;
            sig.hidden = tira.hidden || tira.scrollLeft + tira.clientWidth > tira.scrollWidth - 4;
        };
        tira.addEventListener('scroll', ver, { passive: true });
        new ResizeObserver(ver).observe(tira);
        new MutationObserver(ver).observe(tira, { childList: true, attributes: true, attributeFilter: ['hidden'] });
        ver();
    }

    /** Botones que flotan al bajar: arriba del todo y, si se pasa, volver a la pantalla anterior. */
    function flotantes(caja, volver) {
        const f = el('div', 'sg-flota');
        const boton = (ic, texto, fn) => { const b = el('button', 'sg-red'); b.type = 'button'; b.title = texto; b.setAttribute('aria-label', texto); b.innerHTML = icono(ic); b.onclick = fn; f.append(b); };
        if (volver) boton('chevron-left', 'Volver', () => volver.click());
        // Directo: con miles de fotos por medio, deslizar tardaría y las iría pidiendo.
        boton('arrow-up', 'Arriba del todo', () => scrollTo({ top: 0, behavior: 'instant' }));
        caja.append(f);
        const ver = () => { f.hidden = scrollY < 500; };
        addEventListener('scroll', ver, { passive: true });
        ver();
    }

    return { flotantes, flechas, mayus, icono, peso, el, observar, cerca, imagen, reintentar, linea, resplandor, grupo };
})();
