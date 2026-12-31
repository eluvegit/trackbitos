/* «Recuerdos»: galería de carpetas de Silo. Datos en #srJson; necesita silo-ui.js. */
(() => {
    const { icono, peso, el, observar, cerca, imagen, linea, resplandor, grupo, flotantes, flechas } = SiloUI;
    const $ = id => document.getElementById(id);
    const { carpetas: TODAS, hoy: HOY, base: BASE, ficha: FICHA } = JSON.parse($('srJson').textContent);
    const caja = $('srCarpetas'), puntos = linea($('sgDias'));
    const liso = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    TODAS.forEach(c => { c.busca = liso([c.num, c.titulo, c.cat, c.cuando, ...c.lugares, ...c.personas, ...c.eventos].join(' ')); });

    // El estado va en la dirección: se puede recargar, enlazar y volver.
    const url = new URLSearchParams(location.search);
    const est = { q: url.get('q') || '', cat: url.get('cat') || '', persona: url.get('persona') || '', orden: url.get('orden') || 'recientes', vista: url.get('vista') || 'mosaico' };
    const guardar = () => {
        const p = new URLSearchParams();
        for (const [k, v] of Object.entries(est)) if (v && v !== 'recientes' && v !== 'mosaico') p.set(k, v);
        history.replaceState(null, '', location.pathname + (p.size ? '?' + p : ''));
    };

    const porFecha = d => (a, b) => (a.anio === '') - (b.anio === '') || d * (a.orden - b.orden);
    TODAS.forEach((c, i) => { c.orden = -i; });   // llegan de más reciente a más antigua
    const ORDEN = {
        recientes: porFecha(-1), antiguas: porFecha(1),
        alta: (a, b) => b.num.localeCompare(a.num), 'alta-asc': (a, b) => a.num.localeCompare(b.num),
        grandes: (a, b) => b.bytes - a.bytes,
    };
    if (!ORDEN[est.orden]) est.orden = 'recientes';
    const cuantas = c => [c.fotos ? c.fotos + (c.fotos === 1 ? ' foto' : ' fotos') : '', c.videos ? c.videos + (c.videos === 1 ? ' vídeo' : ' vídeos') : ''].filter(Boolean).join(', ');

    function tarjeta(c, altas, conAnio) {
        const a = el('a', 'sr-tapa' + (c.alta && altas ? ' alta' : ''));
        a.href = FICHA + c.id;
        if (c.color) a.style.backgroundColor = c.color;
        if (c.portada) a.append(imagen(BASE + c.portada + '?v=' + c.v, c.video, c.dura)); else a.insertAdjacentHTML('beforeend', `<span class="sr-nada">${icono(c.videos ? 'film' : 'images')}</span>`);
        a.append(el('span', 'sr-arr', [conAnio ? c.cuando : c.cuando.replace(/ ?(de )?\d{4}$/, ''), c.lugares[0]].filter(Boolean).join(' · ')));
        const p = el('span', 'sr-pie');
        p.append(el('b', '', c.titulo), el('span', '', cuantas(c) || peso(c.bytes)));
        a.append(p);
        return a;
    }
    function fila(c) {
        const a = el('a', 'sg-fila');
        a.href = FICHA + c.id;
        const mini = el('span', 'sg-mini'), t = el('span', 'sg-ftxt');
        if (c.portada) { mini.append(imagen(BASE + c.portada + '?v=' + c.v, c.video, c.dura)); mini.style.backgroundColor = c.color || ''; } else mini.innerHTML = icono('folder2');
        t.append(el('b', '', c.titulo), el('small', '', [c.cuando, c.cat, c.lugares.join(', '), c.personas.join(', ')].filter(Boolean).join(' · ')));
        a.append(mini, t, el('span', 'sg-fnum', cuantas(c)), el('span', 'sg-fpeso', c.bytes ? peso(c.bytes) : ''), el('span', 'sg-fid', c.num));
        return a;
    }

    function pintar() {
        const palabras = liso(est.q).split(/\s+/).filter(Boolean);
        const l = TODAS.filter(c => (!est.cat || c.cat === est.cat) && (!est.persona || c.personas.includes(est.persona)) && palabras.every(p => c.busca.includes(p))).sort(ORDEN[est.orden]);
        const porAnos = est.orden === 'recientes' || est.orden === 'antiguas', filtrado = est.cat || est.persona || est.q;
        const grupos = new Map();
        l.forEach(c => { const k = porAnos ? c.anio || 'Sin fecha' : ''; grupos.has(k) ? grupos.get(k).push(c) : grupos.set(k, [c]); });

        const trozo = document.createDocumentFragment(), secc = [];
        grupos.forEach((cs, k) => {
            const s = el('section', 'sr-anio');
            if (k) { const h = el('h2', '', k); h.append(el('span', '', cs.length + (cs.length === 1 ? ' carpeta' : ' carpetas'))); s.append(h); }
            const g = el('div', est.vista === 'lista' ? 'sg-lista' : 'sr-mosaico');
            // Con pocas, una alta dejaría un hueco al lado.
            g.append(...cs.map(c => est.vista === 'lista' ? fila(c) : tarjeta(c, cs.length > 7, !porAnos)));
            s.append(g); trozo.append(s); secc.push({ s, t: k });
        });
        cerca.disconnect();
        caja.replaceChildren(trozo);
        puntos.poner(porAnos ? secc : []);
        $('srVacio').hidden = l.length > 0;
        $('srGente').hidden = !!filtrado;
        if ($('srHoy')) $('srHoy').hidden = !!filtrado;
        observar($('sg'));

        // Lo que está puesto, para quitarlo de un toque.
        const f = $('srFiltros');
        f.replaceChildren(el('span', 'sr-cuenta', l.length + (l.length === 1 ? ' carpeta' : ' carpetas')));
        if (est.persona) {
            const b = el('button', '', est.persona);
            b.type = 'button'; b.setAttribute('aria-pressed', 'true'); b.setAttribute('aria-label', 'Quitar el filtro ' + est.persona);
            b.insertAdjacentHTML('beforeend', icono('x-lg'));
            b.onclick = () => { est.persona = ''; cambiar(); };
            f.append(b);
        }
        $('srCats').querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b.dataset.cat === est.cat));
    }
    const cambiar = () => { guardar(); pintar(); };

    const contar = f => { const m = new Map(); TODAS.forEach(c => f(c).forEach(x => x && m.set(x, (m.get(x) || 0) + 1))); return [...m].sort((a, b) => b[1] - a[1]); };
    const cats = contar(c => [c.cat]);
    $('srCats').append(...[['', TODAS.length], ...cats].map(([c, n]) => { const b = el('button', '', c || 'Todo'); b.type = 'button'; b.dataset.cat = c; b.append(el('sup', '', n)); return b; }));
    grupo($('srCats'), 'cat', v => { est.cat = v; cambiar(); });

    const gente = contar(c => c.personas).slice(0, 24);
    $('srGente').hidden = !gente.length;
    $('srPersonas').append(...gente.map(([n, k]) => {
        // De cara, una carpeta con foto donde salga con la menor gente posible.
        const c = TODAS.filter(x => x.personas.includes(n) && x.portada && !x.video).sort((a, b) => a.personas.length - b.personas.length)[0];
        const b = el('button'), r = el('span', 'sr-cara');
        b.type = 'button';
        if (c) r.append(imagen(BASE + c.portada + '?v=' + c.v)); else r.innerHTML = icono('person');
        b.append(r, el('b', '', n), el('small', '', k + (k === 1 ? ' carpeta' : ' carpetas')));
        b.onclick = () => { est.persona = n; cambiar(); scrollTo(0, 0); };
        return b;
    }));

    $('srHoyTira')?.append(...HOY.map(h => {
        const a = el('a');
        a.href = `${FICHA}${h.id}?foto=${h.foto}`;
        a.style.backgroundColor = h.color || '';
        a.append(imagen(BASE + h.foto + '?v=' + h.v), el('span', '', h.anio));
        a.setAttribute('aria-label', `${h.anio}: ${h.titulo}`);
        return a;
    }));

    let t = 0;
    $('srQ').value = est.q;
    $('srQ').addEventListener('input', e => { clearTimeout(t); t = setTimeout(() => { est.q = e.target.value.trim(); cambiar(); }, 180); });
    $('srOrden').value = est.orden;
    $('srOrden').onchange = e => { est.orden = e.target.value; cambiar(); };
    grupo($('srModo'), 'modo', v => { est.vista = v; cambiar(); });
    $('srModo').querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b.dataset.modo === est.vista));
    $('srLimpiar').onclick = () => { est.q = est.cat = est.persona = ''; $('srQ').value = ''; cambiar(); };

    [$('srHoyTira'), $('srPersonas'), $('srCats'), $('sgDias')].forEach(flechas);
    flotantes($('sg'));
    resplandor($('sg'), TODAS.slice(0, 40).map(c => c.color));
    pintar();
})();
