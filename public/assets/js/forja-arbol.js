/*
 * Forja: árbol de carpetas de todos los discos censados.
 * Cada fila de forja/carpetas son los archivos que cuelgan directamente de una
 * carpeta; aquí se suman hacia arriba, hasta el disco.
 */
(function () {
    const caja = document.getElementById('arbol');
    if (!caja) return;
    const ramas = caja.querySelector('.fj-ramas'), q = caja.querySelector('input[type=search]');
    const bSolo = caja.querySelector('[data-solo]'), bOrden = caja.querySelector('[data-orden]');
    const num = n => n.toLocaleString('es-ES', { useGrouping: 'always' });
    const normal = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const orden = new Intl.Collator('es', { numeric: true, sensitivity: 'base' });
    let solo = false, palabras = [], raices = [], porTamano = false;
    try { porTamano = localStorage.getItem('forja-orden') === 'tamano'; } catch (e) {}

    function tam(b) {
        const u = ['B', 'KB', 'MB', 'GB', 'TB'];
        let i = 0;
        while (b >= 1000 && i < 4) { b /= 1000; i++; }
        return b.toLocaleString('es-ES', { maximumFractionDigits: i > 3 ? 2 : i > 2 ? 1 : 0 }) + ' ' + u[i];
    }

    const nodo = (nombre, padre) => ({ nombre, padre, hijos: new Map(), n: 0, b: 0, mat: 0, sb: 0, ab: 0, otros: new Set(), propio: null, abierto: false });
    function sumar(x, f) {
        x.n += f[2]; x.b += f[3]; x.mat += f[4]; x.sb += f[6]; x.ab += f[8];
        if (f[7]) f[7].split(', ').forEach(o => x.otros.add(o));
    }

    function montar(filas) {
        const discos = new Map(JSON.parse(caja.dataset.discos).map(d => [d.id, Object.assign(nodo(d.nombre, null), { id: d.id, silo: d.silo })]));
        filas.forEach(f => {
            let x = discos.get(f[0]);
            if (!x) return;
            sumar(x, f);
            if (f[1] !== '(sueltos)') f[1].split('\\').forEach(p => {
                if (!x.hijos.has(p)) x.hijos.set(p, nodo(p, x));
                x = x.hijos.get(p);
                sumar(x, f);
            });
            x.propio = f;
        });
        raices = [...discos.values()];
        // Los archivos que están junto a subcarpetas, en su propia línea: si no, no se sabría por qué su carpeta está en rojo.
        (function sueltos(lista) {
            lista.forEach(x => {
                sueltos([...x.hijos.values()]);
                if (x.propio && (x.hijos.size || !x.padre)) {
                    const s = nodo('Archivos sueltos', x);
                    s.sueltos = true;
                    sumar(s, x.propio);
                    x.hijos.set('\0', s);
                }
                x.busca = normal(x.nombre);
            });
        })(raices);
    }

    const estado = x => x.sb > 0 ? 'roja' : x.ab > 0 ? 'azul' : x.mat > 0 ? 'verde' : 'gris';
    function texto(x, e) {
        if (e === 'gris') return 'Sin fotos, vídeo ni audio';
        const otros = [...x.otros].join(', ');
        if (e === 'verde') return 'También en ' + otros;
        if (e === 'azul') return x.ab >= x.mat ? 'En un solo disco, no preocupa' : tam(x.ab) + ' en un solo disco, no preocupa';
        return x.sb >= x.mat ? 'Sin copia' : tam(x.sb) + ' sin copia';
    }
    const ordenar = l => l.sort((a, b) => (a.sueltos ? 1 : 0) - (b.sueltos ? 1 : 0) || (porTamano ? b.b - a.b : 0) || orden.compare(a.nombre, b.nombre));

    // Con búsqueda: se enseña la carpeta donde se completan las palabras y el camino hasta ella.
    function marcar(x, faltan) {
        const quedan = x.sueltos ? faltan : faltan.filter(p => !x.busca.includes(p));
        x.acierto = quedan.length === 0 && !x.sueltos;
        x.camino = false;
        if (x.acierto) return 1;
        let n = 0;
        x.hijos.forEach(h => { n += marcar(h, quedan); });
        x.camino = n > 0;
        return n;
    }

    function resaltar(el, nombre) {
        const plano = normal(nombre);
        const p = plano.length === nombre.length && palabras.find(w => plano.includes(w));
        if (!p) { el.textContent = nombre; return; }
        const i = plano.indexOf(p), m = document.createElement('mark');
        m.textContent = nombre.slice(i, i + p.length);
        el.append(nombre.slice(0, i), m, nombre.slice(i + p.length));
    }

    function pieza(clase, t) {
        const s = document.createElement('span');
        s.className = clase;
        if (t !== undefined) s.textContent = t;
        return s;
    }
    function icono(clase) {
        const i = document.createElement('i');
        i.className = 'bi ' + clase;
        i.setAttribute('aria-hidden', 'true');
        return i;
    }

    // libre = ya dentro de un acierto: ahí dentro se enseña todo.
    function lista(hijos, libre) {
        const ul = document.createElement('ul');
        ordenar([...hijos]).forEach(x => {
            if (solo && !x.sb) return;
            if (!libre && palabras.length && !x.acierto && !x.camino) return;
            ul.append(rama(x, libre || x.acierto));
        });
        return ul;
    }

    function rama(x, libre) {
        const li = document.createElement('li'), e = estado(x), hoja = !x.hijos.size && !x.silo;
        const b = document.createElement(hoja ? 'div' : 'button');
        b.className = 'fj-rama ' + e + (x.padre ? '' : ' disco');
        const ico = x.sueltos ? 'bi-files' : !x.padre ? 'bi-device-hdd-fill' : { roja: 'bi-folder-fill', azul: 'bi-folder-minus', verde: 'bi-folder-check', gris: 'bi-folder' }[e];
        const nom = pieza('nom');
        resaltar(nom, x.nombre);
        if (!x.padre) {
            const c = icono((e === 'roja' || e === 'azul' ? 'bi-check2' : 'bi-check2-all') + ' fj-check fj-' + (e === 'roja' ? 'gris' : 'verde'));
            nom.append(' ', c);
        }
        const t = pieza('tam', tam(x.b));
        t.title = num(x.n) + ' archivos';
        b.append(hoja ? pieza('fle') : icono('bi-chevron-right fle'), icono(ico + ' ico fj-' + e), nom, t, pieza('est', texto(x, e)));
        li.append(b);
        if (hoja) return li;

        b.type = 'button';
        let dentro = null;
        const poner = abierto => {
            b.setAttribute('aria-expanded', abierto);
            if (abierto && !dentro) {
                dentro = lista(x.hijos.values(), libre);
                if (x.silo && !solo && (libre || !palabras.length)) dentro.append(deSilo(x.silo));
                li.append(dentro);
            }
            if (dentro) dentro.hidden = !abierto;
        };
        const buscando = palabras.length > 0 && !libre;
        poner(buscando ? x.camino : x.abierto);
        b.addEventListener('click', () => {
            const a = b.getAttribute('aria-expanded') !== 'true';
            if (!buscando) x.abierto = a;
            poner(a);
        });
        return li;
    }

    function deSilo(n) {
        const li = document.createElement('li'), a = document.createElement('a');
        a.className = 'fj-rama';
        a.href = caja.dataset.silo;
        a.append(pieza('fle'), icono('bi-archive ico fj-gris'), pieza('nom', num(n) + ' carpetas de Silo'), pieza('tam'), pieza('est', 'Las lleva Silo'));
        li.append(a);
        return li;
    }

    function pintar() {
        palabras = normal(q.value.trim()).split(/\s+/).filter(Boolean);
        if (palabras.length) raices.forEach(x => marcar(x, palabras));
        const ul = lista(raices, false);
        ramas.replaceChildren(ul);
        if (!ul.children.length) {
            ramas.replaceChildren(pieza('sv-nota', palabras.length ? 'No hay ninguna carpeta así' + (solo ? ' sin copia.' : ' en los discos censados.') : 'Todo lo censado tiene copia.'));
        }
        bSolo.classList.toggle('puesto', solo);
        bSolo.setAttribute('aria-pressed', solo);
        bOrden.replaceChildren(icono(porTamano ? 'bi-sort-down' : 'bi-sort-alpha-down'), porTamano ? 'Por tamaño' : 'Por nombre');
    }

    let espera;
    q.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(pintar, 120); });
    bSolo.addEventListener('click', () => { solo = !solo; pintar(); });
    bOrden.addEventListener('click', () => {
        porTamano = !porTamano;
        try { localStorage.setItem('forja-orden', porTamano ? 'tamano' : 'nombre'); } catch (e) {}
        pintar();
    });
    // Las tarjetas de discos abren el suyo en el árbol.
    document.querySelectorAll('[data-abrir]').forEach(a => a.addEventListener('click', () => {
        q.value = '';
        solo = 'rojas' in a.dataset;
        raices.forEach(x => { x.abierto = String(x.id) === a.dataset.abrir; });
        pintar();
    }));

    fetch(caja.dataset.url, { headers: { Accept: 'application/json' } })
        .then(r => r.ok ? r.json() : Promise.reject(new Error(r.status)))
        .then(f => { montar(f); pintar(); })
        .catch(() => { ramas.replaceChildren(pieza('sv-nota', 'No se han podido cargar las carpetas. Recarga la página.')); });
})();
