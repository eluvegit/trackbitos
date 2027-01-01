/* Ficha de carpeta de Silo: mosaico por días, lista, panel de datos y visor. Datos en #sgJson; necesita silo-ui.js. */
(() => {
    const { mayus, icono, peso, el: crear, observar, cerca, imagen, reintentar, linea, resplandor, grupo, flotantes, flechas } = SiloUI;
    const $ = id => document.getElementById(id);
    const { media: TODO, ficheros: FICHEROS, base: BASE, original: ORIGINAL } = JSON.parse($('sgJson').textContent);
    const mosaico = $('sgMosaico'), listado = $('sgLista'), dias = linea($('sgDias')), visor = $('sgVisor'), escena = $('sgEscena'), tira = $('sgTira');
    const SEG_FOTO = 4000;
    let lista = TODO, actual = 0, completo = false, reloj = 0, columnas = 0, ver = 'todo', modo = TODO.length ? 'dias' : 'lista';

    const url = (m, resumen) => BASE + m.id + '?v=' + m.v + (resumen ? '&resumen=1' : '');
    const reloj2 = s => { const h = Math.floor(s / 3600), m = Math.floor(s / 60) % 60, x = String(s % 60).padStart(2, '0'); return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`; };
    // Al mediodía: así el cambio de hora no mueve el día.
    const fmt = (f, o) => new Date(f.slice(0, 10) + 'T12:00').toLocaleDateString('es-ES', o);
    const largo = f => mayus(fmt(f, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));

    // ── Mosaico ──────────────────────────────────────────────────────────
    const nCols = () => { const w = mosaico.clientWidth; return w < 600 ? 2 : w < 900 ? 3 : w < 1500 ? 4 : 5; };

    function item(m, i) {
        const b = document.createElement('button');
        b.type = 'button'; b.className = 'sg-item'; b.dataset.i = i;
        b.style.aspectRatio = `${m.w} / ${m.h}`;
        if (m.color) b.style.backgroundColor = m.color;
        b.setAttribute('aria-label', (m.video ? 'Ver vídeo ' : 'Ver foto ') + m.nombre);
        b.append(imagen(url(m, m.resumen), m.video, m.dura));
        if (m.video) b.insertAdjacentHTML('beforeend', `<span class="sg-dura">${icono('play-fill')}${m.resumen ? 'Resumen de ' : ''}${m.dura ? reloj2(m.dura) : 'Vídeo'}</span>`);
        return b;
    }

    function pintar() {
        columnas = nCols();
        const grupos = new Map();
        lista.forEach((m, i) => { const k = m.fecha ? m.fecha.slice(0, 10) : ''; grupos.has(k) ? grupos.get(k).push(i) : grupos.set(k, [i]); });
        const trozo = document.createDocumentFragment();
        const variosAnos = new Set([...grupos.keys()].filter(Boolean).map(k => k.slice(0, 4))).size > 1;
        const secc = [];
        grupos.forEach((ids, k) => {
            const s = document.createElement('section');
            s.className = 'sg-dia';
            // Un día con pocas ocupa solo sus columnas y deja sitio al siguiente.
            const ancho = grupos.size > 1 ? Math.min(ids.length, columnas) : columnas;
            s.style.gridColumn = 'span ' + ancho;
            if (grupos.size > 1 || k) {
                const h = document.createElement('h2');
                h.textContent = !k ? 'Sin fecha' : ancho > 2 ? largo(k) : mayus(fmt(k, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }));
                h.insertAdjacentHTML('beforeend', `<span>${ids.length}</span>`);
                s.append(h);
            }
            // Cada una a la columna más corta: se ve entera y casi en orden.
            const caja = document.createElement('div'), alto = Array(ancho).fill(0);
            caja.className = 'sg-cols';
            const cols = alto.map(() => caja.appendChild(document.createElement('div')));
            ids.forEach(i => {
                const c = alto.indexOf(Math.min(...alto));
                alto[c] += lista[i].h / lista[i].w + .03;
                cols[c].append(item(lista[i], i));
            });
            s.append(caja);
            trozo.append(s);
            secc.push({ s, k, t: k ? mayus(fmt(k, { weekday: 'short', day: 'numeric', month: 'short', ...(variosAnos ? { year: '2-digit' } : {}) }).replace(',', '')) : 'Sin fecha' });
        });
        cerca.disconnect();
        mosaico.style.setProperty('--cols', columnas);
        mosaico.replaceChildren(trozo);
        observar(mosaico);

        // Con muchos días, un punto por mes: el del primer día que tenga fotos.
        dias.poner(secc.length <= 31 ? secc : secc.filter((d, i) => !i || d.k.slice(0, 7) !== secc[i - 1].k.slice(0, 7))
            .map(d => ({ ...d, t: d.k ? mayus(fmt(d.k, { month: 'short', ...(variosAnos ? { year: '2-digit' } : {}) })) : d.t })));
    }

    // ── Lista ────────────────────────────────────────────────────────────
    // Todos los ficheros, también los que no tienen copia para la web.
    const ICONO = { foto: 'image', video: 'film', otro: 'file-earmark' }, LOTE = 80;
    const sitio = () => new Map(lista.map((m, i) => [m.id, i]));
    const fin = crear('div');
    let resto = [];
    const masFilas = new IntersectionObserver(es => {
        if (!es[0].isIntersecting || !resto.length) return;
        const donde = sitio(), trozo = document.createDocumentFragment();
        resto.splice(0, LOTE).forEach(([id, nombre, tipo, bytes]) => {
            const i = donde.get(id), m = lista[i], f = crear(m ? 'button' : 'div', 'sg-fila');
            const mini = crear('span', 'sg-mini'), t = crear('span', 'sg-ftxt');
            if (m) { f.type = 'button'; f.dataset.i = i; }
            if (m && !m.video) { mini.append(imagen(url(m))); mini.style.backgroundColor = m.color || ''; } else mini.innerHTML = icono(ICONO[tipo] || ICONO.otro);
            const cuando = m?.fecha ? mayus(fmt(m.fecha, { day: 'numeric', month: 'short', year: 'numeric' })) + (m.fecha.length > 10 ? ', ' + m.fecha.slice(11, 16) : '') : '';
            t.append(crear('b', '', nombre), crear('small', '', [cuando, m?.dura ? reloj2(m.dura) : '', m ? '' : 'sin copia para verla aquí'].filter(Boolean).join(' · ')));
            f.append(mini, t, crear('span', 'sg-fpeso', bytes ? peso(bytes) : ''));
            trozo.append(f);
        });
        fin.before(trozo);
        observar(listado);
        masFilas.unobserve(fin); masFilas.observe(fin);   // por si aún cabe otro lote
    }, { rootMargin: '600px' });

    function pintarLista() {
        const orden = sitio();
        resto = FICHEROS.filter(f => ver === 'todo' || f[2] === ver)
            .sort((a, b) => (orden.get(a[0]) ?? 1e9) - (orden.get(b[0]) ?? 1e9) || a[1].localeCompare(b[1], 'es', { numeric: true }));
        listado.replaceChildren(fin);
        masFilas.unobserve(fin); masFilas.observe(fin);
    }

    function repintar() {
        const l = modo === 'lista';
        cerca.disconnect();
        mosaico.hidden = l; listado.hidden = !l;
        if (l) { mosaico.replaceChildren(); dias.poner([]); pintarLista(); } else { listado.replaceChildren(); resto = []; pintar(); }
    }
    new ResizeObserver(() => { if (modo === 'dias' && nCols() !== columnas) pintar(); }).observe(mosaico);
    [mosaico, listado].forEach(c => c.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) abrir(+b.dataset.i); }));
    grupo($('sgFiltros'), 'ver', v => { ver = v; lista = TODO.filter(m => v === 'todo' || m.video === (v === 'video')); repintar(); });
    grupo($('sgModo'), 'modo', v => { modo = v; repintar(); });

    // Panel de datos
    const hoja = $('sgHoja');
    $('sgInfo').onclick = () => hoja.showModal();
    $('sgHojaX').onclick = () => hoja.close();
    $('sgCopiar').onclick = async e => {
        const b = e.currentTarget, t = b.querySelector('span');
        try { await navigator.clipboard.writeText(b.dataset.nombre); } catch { return; }
        t.textContent = 'Copiado';
        setTimeout(() => { t.textContent = 'Copiar nombre'; }, 1200);
    };
    hoja.addEventListener('click', e => { if (e.target === hoja) hoja.close(); });   // fuera del panel

    // Volver a la página de Silo de la que vienes, por el historial: así sigue donde estaba, con sus filtros.
    $('sgVolver').addEventListener('click', e => {
        const de = new URL(document.referrer || location.href);
        if (de.origin === location.origin && /\/silo(\/|$)/.test(de.pathname) && de.pathname !== location.pathname) { e.preventDefault(); history.back(); }
    });
    flechas($('sgDias'));
    flotantes($('sg'), $('sgVolver'));
    resplandor($('sg'), TODO.map(m => m.color));
    repintar();
    if (!TODO.length) return;   // sin copias no hay visor

    // ── Visor ────────────────────────────────────────────────────────────
    function vaciar() {
        const v = escena.querySelector('video');
        if (v) { v.pause(); v.removeAttribute('src'); v.load(); }
        escena.replaceChildren();
    }
    const enPase = () => visor.classList.contains('pase');

    function mostrar() {
        const m = lista[actual], corto = m.resumen && !completo;
        clearTimeout(reloj);
        vaciar();
        const hora = m.fecha && m.fecha.length > 10 ? ', ' + m.fecha.slice(11, 16) : '';
        $('sgFecha').textContent = m.fecha ? mayus(fmt(m.fecha, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })) + hora : 'Sin fecha';
        $('sgCuenta').textContent = `${actual + 1} de ${lista.length}`;
        $('sgFondo').style.backgroundColor = m.color || '#5e4a96';
        const b = $('sgCompleto');
        b.hidden = !m.resumen;
        b.textContent = corto ? `Ver completo (${reloj2(m.dura)}, ${peso(m.bytes)})` : 'Ver resumen';
        const datos = [['Archivo', m.nombre], ['Fecha', m.fecha ? largo(m.fecha) + hora : 'No la tiene guardada, o no cuadra con la de la carpeta']];
        if (m.dura) datos.push(['Duración', reloj2(m.dura) + (corto ? ' (estás viendo el resumen de 1 minuto)' : '')]);
        if (ORIGINAL) datos.push(['Original', ORIGINAL]);
        $('sgDatos').firstElementChild.replaceChildren(...datos.map(([a, c]) => {
            const d = document.createElement('div'), t = document.createElement('dt'), x = document.createElement('dd');
            t.textContent = a; x.textContent = c; d.append(t, x); return d;
        }));

        const el = document.createElement(m.video ? 'video' : 'img');
        if (m.video) {
            el.controls = !enPase(); el.autoplay = true; el.playsInline = true;
            el.onended = () => { if (enPase()) mover(1); };
        } else {
            el.alt = m.nombre;
            el.onload = () => { if (enPase()) reloj = setTimeout(() => mover(1), SEG_FOTO); };
        }
        reintentar(el, url(m, corto));
        el.onerror = () => { if (enPase()) reloj = setTimeout(() => mover(1), 500); };
        el.src = url(m, corto);
        escena.append(el);
        const s = lista[actual + 1];
        if (s && !s.video) new Image().src = url(s);
        pintarTira();
    }

    function pintarTira() {
        if (enPase()) return;
        const lado = Math.ceil(innerWidth / 108) + 1, trozo = [];
        for (let i = actual - lado; i <= actual + lado; i++) {
            const m = lista[i], b = document.createElement('button');
            b.type = 'button';
            if (!m) { b.style.visibility = 'hidden'; b.tabIndex = -1; trozo.push(b); continue; }   // hueco: mantiene centrada la actual
            b.dataset.i = i;
            b.setAttribute('aria-label', m.nombre);
            if (i === actual) b.setAttribute('aria-current', 'true');
            if (m.color) b.style.backgroundColor = m.color;
            if (m.video) b.innerHTML = icono('play-fill');
            else { const im = document.createElement('img'); im.alt = ''; im.decoding = 'async'; reintentar(im, url(m)); im.src = url(m); b.append(im); }
            trozo.push(b);
        }
        tira.replaceChildren(...trozo);
    }

    function mostrarVisor() {
        if (visor.open) return;
        visor.showModal();
        history.pushState({ sg: 1 }, '');   // el «atrás» del móvil cierra la foto, no la página
    }
    function abrir(i) { actual = i; completo = false; mostrarVisor(); mostrar(); }
    const mover = d => abrir((actual + d + lista.length) % lista.length);
    const cerrar = () => { if (history.state?.sg) history.back(); else visor.close(); };
    addEventListener('popstate', () => { if (visor.open) visor.close(); });

    function pase(si) {
        visor.classList.toggle('pase', si);
        $('sgVPase').innerHTML = icono('play-fill') + 'Pase de fotos';
        if (si) $('sgLienzo').requestFullscreen?.().catch(() => {});
        else if (document.fullscreenElement) document.exitFullscreen();
    }
    const parar = () => { pase(false); clearTimeout(reloj); const v = escena.querySelector('video'); if (v) v.controls = true; pintarTira(); };
    pase(false);

    $('sgPase').onclick = () => {
        // Empieza por el día que se está viendo.
        const i = +(dias.seccion()?.querySelector('[data-i]').dataset.i ?? 0);
        mostrarVisor(); pase(true); abrir(i);   // la pantalla completa exige el visor ya abierto
    };
    $('sgVPase').onclick = () => { pase(true); mostrar(); };
    $('sgAnt').onclick = () => mover(-1);
    $('sgSig').onclick = () => mover(1);
    $('sgCerrar').onclick = cerrar;
    $('sgCompleto').onclick = () => { completo = !completo; mostrar(); };
    $('sgDatosBtn').onclick = e => { const d = $('sgDatos'); d.hidden = !d.hidden; e.currentTarget.setAttribute('aria-expanded', !d.hidden); };
    tira.addEventListener('click', e => { const b = e.target.closest('[data-i]'); if (b) abrir(+b.dataset.i); });
    visor.addEventListener('cancel', e => { e.preventDefault(); enPase() ? parar() : cerrar(); });
    visor.addEventListener('close', () => {
        if (enPase()) pase(false);
        clearTimeout(reloj); vaciar(); tira.replaceChildren();
        (modo === 'lista' ? listado : mosaico).querySelector(`[data-i="${actual}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'instant' });
    });
    document.addEventListener('fullscreenchange', () => { if (!document.fullscreenElement && enPase()) parar(); });
    visor.addEventListener('keydown', e => {
        if (e.target.tagName === 'VIDEO') return;   // ahí las flechas avanzan el vídeo
        if (e.key === 'ArrowLeft') mover(-1);
        if (e.key === 'ArrowRight') mover(1);
    });
    escena.addEventListener('click', () => { if (enPase()) parar(); });
    let x0 = null;
    escena.addEventListener('touchstart', e => { x0 = e.touches.length === 1 && e.target.tagName !== 'VIDEO' ? e.touches[0].clientX : null; }, { passive: true });
    escena.addEventListener('touchend', e => {
        if (x0 === null || (window.visualViewport?.scale ?? 1) > 1.05) return;   // ampliada: el dedo mueve la foto
        const d = e.changedTouches[0].clientX - x0; x0 = null;
        if (Math.abs(d) > 50) mover(d < 0 ? 1 : -1);
    });

    // «Un día como hoy» enlaza a una foto concreta: ?foto=ID
    const pedida = TODO.findIndex(m => m.id === +new URLSearchParams(location.search).get('foto'));
    if (pedida >= 0) {
        history.replaceState(null, '', location.pathname);
        abrir(pedida);
    }
})();
