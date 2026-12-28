(function (global) {
    'use strict';

    var MARCA = 2871202387, MARCA_OBJETO = 2871202388, TAM_OBJETO = 216;
    // Chitubox pone la segunda placa del proyecto a 257 mm a la derecha de la primera.
    var PASO_PLACA = 257, MAX_Y = 75;

    function noSeLee() {
        return new Error('No sé leer este fichero. ¿Es un proyecto .ctp de Chitubox? Si lo es, puede que Chitubox haya cambiado el formato.');
    }

    async function trozo(fichero, desde, largo) {
        if (desde < 0 || largo < 1 || desde + largo > fichero.size) throw noSeLee();
        return new DataView(await fichero.slice(desde, desde + largo).arrayBuffer());
    }

    function u64(v, p) { return v.getUint32(p, true) + v.getUint32(p + 4, true) * 4294967296; }

    async function leer(fichero) {
        var cab = await trozo(fichero, 0, 64);
        var n = cab.getUint32(4, true);
        if (cab.getUint32(0, true) !== MARCA || n < 1 || n > 5000) throw noSeLee();

        var v = await trozo(fichero, u64(cab, 24), n * TAM_OBJETO);
        var objetos = [], ini = Infinity, fin = 0;
        for (var i = 0; i < n; i++) {
            var p = i * TAM_OBJETO, desde = u64(v, p + 184), largo = v.getUint32(p + 176, true);
            var x = v.getFloat32(p + 8, true), y = v.getFloat32(p + 12, true);
            if (v.getUint32(p, true) !== MARCA_OBJETO || largo < 1 || largo > 1000 || !isFinite(x) || !isFinite(y)) throw noSeLee();
            objetos.push({ x: x, y: y, desde: desde, largo: largo });
            ini = Math.min(ini, desde);
            fin = Math.max(fin, desde + largo);
        }
        if (fin - ini > 5000000) throw noSeLee();
        var nombres = await trozo(fichero, ini, fin - ini), texto = new TextDecoder('utf-8');
        return objetos.map(function (o) {
            return { x: o.x, y: o.y, nombre: texto.decode(new Uint8Array(nombres.buffer, o.desde - ini, o.largo)) };
        });
    }

    function separar(objetos) {
        var grupos = [[], []];
        objetos.forEach(function (o) {
            var i = Math.round(o.x / PASO_PLACA);
            if (i < 0 || i > 1 || Math.abs(o.y) > MAX_Y) {
                throw new Error('Este proyecto tiene más de dos placas, o piezas fuera de ellas, y no sé separarlas.');
            }
            grupos[i].push(o);
        });
        return grupos.filter(function (g) { return g.length; });
    }

    function guiones(t) { return t.replace(/[^A-Za-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '').toLowerCase(); }

    // stl.py quita las tildes; la descarga de la web las cambia por un guion.
    function slugs(p) {
        var formas = [
            function (t) { return guiones((t || '').normalize('NFKD').replace(/[^\x00-\x7f]/g, '')); },
            function (t) { return guiones(t || ''); }
        ].map(function (f) { return [f(p.familia), f(p.variante)].filter(Boolean).join('-'); });
        return formas[0] === formas[1] ? [formas[0]] : formas;
    }

    function indice(catalogo) {
        var ix = { sku: {}, slug: {}, pieza: {} };
        catalogo.forEach(function (p) {
            ix.pieza[p.id] = p;
            if (p.sku) ix.sku[p.sku.toLowerCase()] = p.id;
            slugs(p).forEach(function (s) { (ix.slug[s] = ix.slug[s] || []).push(p.id); });
        });
        return ix;
    }

    var COPIA = /\s*(?:-\s*(?:copia|copy)(?:\s*\(\d+\))?|\(\d+\))\s*$/i;

    function identificar(nombre, ix) {
        var limpio = nombre.normalize('NFC').replace(/ #\d+$/, '').trim();
        if (/_plug$/.test(limpio)) return { ignorar: true };
        var base = limpio.replace(/\.(stl|obj|3mf)\b.*$/i, '');
        var sin = { nombre: limpio.replace(/ \(hollowed out\)$/, '') };

        var ref = base.match(/^(S-\d+)-/i), id = ref ? ix.sku[ref[1].toLowerCase()] : undefined;
        var resto = ref ? base.slice(ref[0].length) : base;
        var m = resto.match(/^(.+?)-v\d{3,}(?:-(.*))?$/i);
        if (m) {
            if (id === undefined) {
                var ids = ix.slug[m[1].toLowerCase()] || [];
                if (ids.length !== 1) return sin;
                id = ids[0];
            }
            return { id: id, trozo: (m[2] || '').replace(COPIA, '').toLowerCase() };
        }
        if (id !== undefined) return { id: id, trozo: '' };

        // Nombre recortado al copiar el fichero: vale si solo puede ser una pieza.
        var copia = (resto.match(COPIA) || [''])[0].trim();
        var corto = resto.replace(COPIA, '').toLowerCase(), posibles = {};
        if (corto.length < 20) return sin;
        Object.keys(ix.slug).forEach(function (s) {
            if (s.indexOf(corto) === 0) ix.slug[s].forEach(function (i) { posibles[i] = true; });
        });
        posibles = Object.keys(posibles);
        return posibles.length === 1 ? { id: Number(posibles[0]), trozo: copia, dudoso: sin.nombre } : sin;
    }

    function contar(objetos, ix) {
        var c = { piezas: {}, sueltos: {}, ignorados: 0 };
        objetos.forEach(function (o) {
            var r = identificar(o.nombre, ix);
            if (r.ignorar) { c.ignorados++; return; }
            if (r.id === undefined) { c.sueltos[r.nombre] = (c.sueltos[r.nombre] || 0) + 1; return; }
            var p = c.piezas[r.id] = c.piezas[r.id] || { trozos: {}, dudoso: null };
            p.trozos[r.trozo] = (p.trozos[r.trozo] || 0) + 1;
            p.dudoso = p.dudoso || r.dudoso || null;
        });
        return c;
    }

    function unidades(trozos) {
        var ns = Object.keys(trozos).map(function (t) { return trozos[t]; });
        var max = Math.max.apply(null, ns), min = Math.min.apply(null, ns);
        return { n: max, desigual: max !== min };
    }

    function comparar(placa, conteo, ix) {
        var aqui = {}, hay = {}, filas = [];
        placa.lineas.forEach(function (l) { aqui[l.variante_id] = (aqui[l.variante_id] || 0) + l.cantidad; });
        Object.keys(conteo.piezas).forEach(function (id) { hay[id] = conteo.piezas[id]; });

        // Una pieza compuesta llega a Chitubox como sus componentes.
        placa.lineas.forEach(function (l) {
            if (!l.componentes.length || hay[l.variante_id]) return;
            var suyos = l.componentes.filter(function (c) { return hay[c] && aqui[c] === undefined; });
            if (!suyos.length) return;
            var trozos = {};
            suyos.forEach(function (c) {
                trozos[(ix.pieza[c].familia || '') + ' ' + ix.pieza[c].variante] = unidades(hay[c].trozos).n;
                delete hay[c];
            });
            hay[l.variante_id] = { trozos: trozos, dudoso: null, revisar: suyos.length < l.componentes.length };
        });

        Object.keys(Object.assign({}, aqui, hay)).forEach(function (id) {
            var h = hay[id], a = aqui[id] || 0, u = h ? unidades(h.trozos) : { n: 0, desigual: false };
            if (!a && !u.n) return;
            filas.push({
                id: Number(id), aqui: a, chitu: u.n, dif: u.n - a,
                trozos: h && (u.desigual || h.revisar) ? h.trozos : null,
                dudoso: h ? h.dudoso : null
            });
        });
        return {
            placa: placa,
            iguales: filas.filter(function (f) { return !f.dif && !f.trozos; }).length,
            filas: filas.filter(function (f) { return f.dif || f.trozos; }),
            sueltos: conteo.sueltos,
            ignorados: conteo.ignorados,
            distancia: filas.reduce(function (s, f) { return s + Math.abs(f.dif); }, 0)
        };
    }

    function cruzar(a, b) {
        a.filas.forEach(function (fa) {
            b.filas.forEach(function (fb) {
                if (fa.id === fb.id && fa.dif && fa.dif === -fb.dif && !fa.trozos && !fb.trozos) {
                    fa.otra = b.placa.id;
                    fb.otra = a.placa.id;
                }
            });
        });
    }

    /** Qué placa es cada mitad: la abierta y la que mejor le encaje de las vecinas. */
    function proponer(conteos, placas, actual, ix) {
        var mejor = null;
        placas.forEach(function (p) {
            if (p.id === actual.id) return;
            [[actual, p], [p, actual]].forEach(function (par) {
                var d = comparar(par[0], conteos[0], ix).distancia + comparar(par[1], conteos[1], ix).distancia;
                if (!mejor || d < mejor.d) mejor = { d: d, ids: [par[0].id, par[1].id] };
            });
        });
        return mejor ? mejor.ids : null;
    }

    /** Otra placa a la que el fichero se parece claramente más que a la abierta. */
    function sePareceMas(conteo, placas, actual, ix) {
        var propia = comparar(actual, conteo, ix).distancia, mejor = null;
        placas.forEach(function (p) {
            if (p.id === actual.id) return;
            var d = comparar(p, conteo, ix).distancia;
            if (d < propia / 2 && (!mejor || d < mejor.d)) mejor = { d: d, placa: p };
        });
        return mejor ? mejor.placa : null;
    }

    var api = { leer: leer, separar: separar, indice: indice, identificar: identificar, contar: contar, comparar: comparar, cruzar: cruzar, proponer: proponer, sePareceMas: sePareceMas };
    if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }

    // ------------------------------------------------------------ bitácora

    var entrada = document.querySelector('[data-chitubox-fichero]');
    var caja = document.querySelector('[data-chitubox]');
    if (!entrada || !caja) return;

    var grupos = null, nombreFichero = '', elegidas = null;

    function el(etiqueta, clase, texto) {
        var e = document.createElement(etiqueta);
        if (clase) e.className = clase;
        if (texto !== undefined) e.textContent = texto;
        return e;
    }
    function nombrePieza(p) { return p ? [p.familia, p.variante].filter(Boolean).join(' · ') : '(pieza borrada)'; }

    function foto(p) {
        if (!p || !p.foto) {
            var hueco = el('span', 'bt-pz-th vacia');
            hueco.append(el('i', 'bi bi-box'));
            return hueco;
        }
        var img = el('img', 'bt-pz-th');
        img.src = p.foto;
        img.alt = '';
        img.loading = 'lazy';
        return img;
    }

    function mensaje(texto, malo) {
        caja.hidden = false;
        caja.replaceChildren(el('p', malo ? 'e-bad' : 't3', texto));
    }

    function explicacion(f) {
        if (f.trozos) {
            return 'Trozos: ' + Object.keys(f.trozos).map(function (t) { return (t || 'sin nombre') + ' ' + f.trozos[t]; }).join(', ') + '. Míralo tú.';
        }
        if (f.otra) return f.dif > 0 ? 'Va en esta placa, pero la tienes apuntada en la #' + f.otra : 'En Chitubox va en la #' + f.otra + ', no en esta';
        if (!f.aqui) return 'No está apuntada en esta placa';
        if (!f.chitu) return 'No la encuentro en Chitubox';
        return f.dif > 0 ? 'Hay ' + f.dif + ' más en Chitubox' : 'Hay ' + (-f.dif) + ' menos en Chitubox';
    }

    function pintarPlaca(r, ix) {
        var sec = el('div', 'bt-chi-p'), sueltos = Object.keys(r.sueltos);
        var cab = el('div', 'bt-chi-c');
        cab.append(el('b', '', r.placa.nombre));
        cab.append(el('span', 'fv-estado ' + (r.filas.length ? 'e-warn' : (sueltos.length ? 'e-neu' : 'e-ok')),
            r.filas.length ? r.filas.length + ' por mirar' : (sueltos.length ? 'Solo quedan nombres sin reconocer' : 'Todo cuadra')));
        cab.append(el('span', 't3', r.iguales + ' coinciden'));
        sec.append(cab);

        if (r.placa.alta && r.filas.length) {
            sec.append(el('p', 'e-warn', 'Ya está dada de alta: si corriges cantidades en esta placa, cambia el stock. Si después hiciste un recuento, puede que ya esté cuadrado.'));
        }
        if (r.filas.length) {
            var t = el('div', 'bt-chi-t');
            ['', 'Aquí', 'Chitubox', 'Pieza'].forEach(function (h, i) { t.append(el('span', 'h' + (i < 3 ? ' c' : ''), h)); });
            r.filas.forEach(function (f) {
                var n = el('span', 'n');
                n.append(el('b', '', nombrePieza(ix.pieza[f.id])), el('small', '', explicacion(f)));
                if (f.dudoso) n.append(el('small', '', 'Nombre recortado: «' + f.dudoso + '»'));
                t.append(foto(ix.pieza[f.id]), el('span', 'c fv-mono', String(f.aqui)), el('span', 'c fv-mono' + (f.dif ? ' e-warn' : ''), f.trozos ? '?' : String(f.chitu)), n);
            });
            sec.append(t);
        }
        if (sueltos.length) {
            var s = el('div', 'bt-chi-s');
            s.append(el('p', 't3', 'No sé qué pieza son estos objetos. Pueden ser las que arriba salen como no encontradas:'));
            sueltos.forEach(function (n) {
                var l = el('div');
                l.append(el('span', 'fv-mono', String(r.sueltos[n])), el('span', '', n));
                s.append(l);
            });
            sec.append(s);
        }
        if (r.ignorados) sec.append(el('p', 't3', r.ignorados + ' tapones de vaciado, que no cuentan.'));
        return sec;
    }

    // Lo que se acaba de tocar en la bitácora se guarda solo: esperar a que esté.
    async function esperarGuardado() {
        var ind = document.getElementById('btGuardado');
        for (var i = 0; i < 40 && ind && /sin guardar|Guardando/.test(ind.textContent); i++) {
            await new Promise(function (ok) { setTimeout(ok, 150); });
        }
    }

    async function repasar() {
        await esperarGuardado();
        var resp = await fetch(caja.dataset.url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        var d = await resp.json().catch(function () { return null; });
        if (!resp.ok || !d || !d.ok) throw new Error('No he podido pedir las piezas de la placa. Recarga la página y prueba otra vez.');

        var ix = indice(d.catalogo);
        var actual = d.placas.find(function (p) { return p.id === d.placa_id; });
        var porId = function (id) { return d.placas.find(function (p) { return p.id === id; }); };
        var conteos = grupos.map(function (g) { return contar(g, ix); });
        var piezas = [];

        var cab = el('div', 'bt-chi-c');
        cab.append(el('span', 't3', nombreFichero));
        var otra = el('button', 'fv-link', 'Comparar otra vez');
        otra.type = 'button';
        otra.addEventListener('click', lanzar);
        cab.append(otra);
        piezas.push(cab);

        if (conteos.length === 1) {
            var parecida = sePareceMas(conteos[0], d.placas, actual, ix);
            if (parecida) piezas.push(el('p', 'e-warn', '¿Es el fichero de esta placa? Se parece más a «' + parecida.nombre + '».'));
            piezas.push(pintarPlaca(comparar(actual, conteos[0], ix), ix));
        } else {
            elegidas = elegidas || proponer(conteos, d.placas, actual, ix);
            if (!elegidas) throw new Error('El proyecto tiene dos placas y no encuentro otra con la que compararlo.');
            var elegir = el('div', 'bt-chi-e');
            ['Placa izquierda', 'Placa derecha'].forEach(function (titulo, i) {
                var campo = el('label', 'bt-campo'), sel = el('select', 'bt-ed');
                campo.append(el('span', 'bt-lbl', titulo + ' en Chitubox'));
                d.placas.forEach(function (p) { sel.add(new Option(p.nombre, p.id, false, p.id === elegidas[i])); });
                sel.addEventListener('change', function () { elegidas[i] = Number(sel.value); lanzar(); });
                campo.append(sel);
                elegir.append(campo);
            });
            piezas.push(elegir);
            if (elegidas[0] === elegidas[1]) {
                piezas.push(el('p', 'e-bad', 'Has elegido la misma placa en los dos lados.'));
            } else {
                var a = comparar(porId(elegidas[0]), conteos[0], ix), b = comparar(porId(elegidas[1]), conteos[1], ix);
                cruzar(a, b);
                piezas.push(pintarPlaca(a, ix), pintarPlaca(b, ix));
            }
        }
        caja.hidden = false;
        caja.replaceChildren.apply(caja, piezas);
    }

    function lanzar() { return repasar().catch(function (e) { mensaje(e.message, true); }); }

    entrada.addEventListener('change', async function () {
        var f = entrada.files[0];
        entrada.value = '';
        if (!f) return;
        mensaje('Leyendo ' + f.name + '…');
        try {
            nombreFichero = f.name;
            elegidas = null;
            grupos = separar(await leer(f));
        } catch (e) {
            mensaje(e.message, true);
            return;
        }
        lanzar();
    });
})(typeof window !== 'undefined' ? window : globalThis);
