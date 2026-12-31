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
        var m = resto.match(/^(.+?)-v(\d{3,})(?:-(.*))?$/i);
        if (m) {
            if (id === undefined) {
                var ids = ix.slug[m[1].toLowerCase()] || [];
                if (ids.length !== 1) return sin;
                id = ids[0];
            }
            return { id: id, version: Number(m[2]), trozo: (m[3] || '').replace(COPIA, '').toLowerCase() };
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
            var p = c.piezas[r.id] = c.piezas[r.id] || { trozos: {}, versiones: {}, dudoso: null };
            var v = (ix.pieza[r.id].versiones || []).indexOf(r.version) >= 0 ? r.version : 0;
            p.trozos[r.trozo] = (p.trozos[r.trozo] || 0) + 1;
            p.versiones[v] = p.versiones[v] || {};
            p.versiones[v][r.trozo] = (p.versiones[v][r.trozo] || 0) + 1;
            p.dudoso = p.dudoso || r.dudoso || null;
        });
        return c;
    }

    function unidades(trozos) {
        var ns = Object.keys(trozos).map(function (t) { return trozos[t]; });
        var max = Math.max.apply(null, ns), min = Math.min.apply(null, ns);
        return { n: max, desigual: max !== min };
    }

    /** Copias por versión. version null = el fichero no la dice y se respeta la apuntada. */
    function lineasDe(h, n) {
        var nums = Object.keys(h.versiones || {}).map(Number).sort(function (a, b) { return a - b; });
        if (nums.length > 1 && nums[0] > 0) {
            var ls = nums.map(function (v) { var u = unidades(h.versiones[v]); return { version: v, cantidad: u.n, desigual: u.desigual }; });
            var suma = ls.reduce(function (s, l) { return s + l.cantidad; }, 0);
            if (suma === n && !ls.some(function (l) { return l.desigual; })) {
                return ls.map(function (l) { return { version: l.version, cantidad: l.cantidad }; });
            }
        }
        // Con trozos de versiones mezcladas no se puede decir cuál es.
        return [{ version: nums.length === 1 && nums[0] ? nums[0] : null, cantidad: n }];
    }

    function otraVersion(lineas, apuntadas) {
        if (lineas.some(function (l) { return l.version === null; })) return null;
        var a = {}, b = {};
        lineas.forEach(function (l) { a[l.version] = true; });
        apuntadas.forEach(function (l) { b[l.version] = true; });
        var distintas = Object.keys(a).sort().join() !== Object.keys(b).sort().join();
        return distintas ? lineas.map(function (l) { return l.version; }) : null;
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
            var apuntadas = placa.lineas.filter(function (l) { return l.variante_id === Number(id); });
            var lineas = h ? lineasDe(h, u.n) : [];
            filas.push({
                id: Number(id), aqui: a, chitu: u.n, dif: u.n - a,
                lineas: lineas,
                version: a && h ? otraVersion(lineas, apuntadas) : null,
                soloPartes: apuntadas.some(function (l) { return !l.cantidad; }),
                trozos: h && (u.desigual || h.revisar) ? h.trozos : null,
                dudoso: h ? h.dudoso : null
            });
        });
        var bien = function (f) { return !f.dif && !f.trozos && !f.version; };
        return {
            placa: placa,
            iguales: filas.filter(bien).length,
            filas: filas.filter(function (f) { return !bien(f); }),
            sueltos: conteo.sueltos,
            ignorados: conteo.ignorados,
            unidades: filas.reduce(function (s, f) { return s + f.chitu; }, 0),
            comunes: filas.filter(function (f) { return f.aqui && f.chitu; }).length,
            distancia: filas.reduce(function (s, f) { return s + Math.abs(f.dif); }, 0)
        };
    }

    /** Qué se cambia solo y qué se deja para que lo mire el usuario. */
    function planear(r) {
        var plan = { poner: [], quitar: [], mirar: [] }, haySueltos = Object.keys(r.sueltos).length > 0;
        r.filas.forEach(function (f) {
            if (f.soloPartes || (f.trozos && f.aqui)) plan.mirar.push(f);
            else if (f.chitu) plan.poner.push(f);
            else (haySueltos ? plan.mirar : plan.quitar).push(f);
        });
        return plan;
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
        return mejor ? mejor.ids : [actual.id, 0];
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

    /** La placa apuntada que lleva casi lo mismo (hasta un cuarto de diferencia). */
    function parecida(conteo, placas, ix) {
        var mejor = null;
        placas.forEach(function (p) {
            var r = comparar(p, conteo, ix);
            if (r.unidades && r.distancia <= r.unidades / 4 && (!mejor || r.distancia < mejor.d)) mejor = { d: r.distancia, placa: p };
        });
        return mejor ? mejor.placa : null;
    }

    function numeroDe(nombre) {
        var m = nombre.match(/^\s*#(\d+)/);
        return m ? Number(m[1]) : 0;
    }

    /** Placa de cada mitad del fichero; 0 = placa nueva. */
    function destinos(conteos, placas, actual, numero, ix) {
        if (actual && conteos.length === 1) return [actual.id];
        if (actual) {
            return proponer(conteos, placas, actual, ix).map(function (id, i) {
                if (id === actual.id || !id) return id;
                var p = placas.find(function (x) { return x.id === id; }), r = comparar(p, conteos[i], ix);
                return !p.lineas.length || r.distancia <= r.unidades / 2 ? id : 0;
            });
        }
        if (conteos.length === 1 && numero && placas.some(function (p) { return p.id === numero; })) return [numero];
        var usadas = {};
        return conteos.map(function (c) {
            // Igual que una ya impresa suele ser una repetición: placa nueva.
            var p = parecida(c, placas.filter(function (x) { return !x.impresa && !usadas[x.id]; }), ix);
            if (p) usadas[p.id] = true;
            return p ? p.id : 0;
        });
    }

    /** Por qué no hacerlo del tirón. Vacío = se hace. */
    function motivos(conteos, placas, actual, elegidas, numero, ix) {
        var m = [], porId = function (id) { return placas.find(function (p) { return p.id === id; }); };
        if (actual && conteos.length === 1) {
            if (actual.lineas.length) {
                var r = comparar(actual, conteos[0], ix), otra = sePareceMas(conteos[0], placas, actual, ix);
                if (otra) m.push('¿Es el fichero de esta placa? Se parece más a «' + otra.nombre + '».');
                else if (!r.comunes) m.push('¿Es el fichero de esta placa? No coincide ninguna pieza.');
            }
            if (!m.length && numero && numero !== actual.id && porId(numero)) m.push('¿Es el fichero de esta placa? El nombre dice #' + numero + '.');
            if (actual.alta) m.push('Mira los cambios antes: esta placa ya cuenta en el stock.');
        } else if (actual) {
            m.push('El fichero lleva dos placas. Comprueba cuál es cada una.');
        } else {
            var ya = {};
            conteos.forEach(function (c, i) {
                var p = elegidas[i] ? porId(elegidas[i]) : parecida(c, placas, ix);
                if (p) ya[p.nombre] = true;
            });
            if (Object.keys(ya).length) {
                m.push('Ya tienes apuntada una placa que se parece: «' + Object.keys(ya).join('» y «') + '». Si es la misma, elígela; si la has repetido, crea una nueva.');
            }
        }
        return m;
    }

    var api = { leer: leer, separar: separar, indice: indice, identificar: identificar, contar: contar, comparar: comparar, planear: planear, proponer: proponer, sePareceMas: sePareceMas, parecida: parecida, numeroDe: numeroDe, destinos: destinos, motivos: motivos };
    if (typeof module !== 'undefined' && module.exports) { module.exports = api; return; }

    // ------------------------------------------------------------ página

    var entrada = document.querySelector('[data-chitubox-fichero]');
    var caja = document.querySelector('[data-chitubox]');
    if (!entrada || !caja) return;

    // Sin placa abierta estamos en el listado: el fichero crea la placa.
    var PLACA = Number(caja.dataset.placa || 0), GUARDADO = 'chitubox-hecho';
    var grupos = null, nombreFichero = '', elegidas = null, aMano = false;

    function el(etiqueta, clase, texto) {
        var e = document.createElement(etiqueta);
        if (clase) e.className = clase;
        if (texto !== undefined) e.textContent = texto;
        return e;
    }
    function boton(clase, texto, alPulsar) {
        var b = el('button', clase, texto);
        b.type = 'button';
        b.addEventListener('click', alPulsar);
        return b;
    }
    function nombrePieza(p) { return p ? [p.familia, p.variante].filter(Boolean).join(' · ') : '(pieza borrada)'; }
    function vNum(n) { return 'v' + String(n).padStart(3, '0'); }

    function foto(src) {
        if (!src) {
            var hueco = el('span', 'bt-pz-th vacia');
            hueco.append(el('i', 'bi bi-box'));
            return hueco;
        }
        var img = el('img', 'bt-pz-th');
        img.src = src;
        img.alt = '';
        img.loading = 'lazy';
        return img;
    }

    function mensaje(texto, malo) {
        caja.hidden = false;
        caja.replaceChildren(el('p', malo ? 'e-bad' : 't3', texto));
    }

    function trozosTexto(f) {
        return Object.keys(f.trozos).map(function (t) { return (t || 'sin nombre') + ' ' + f.trozos[t]; }).join(', ');
    }

    /** Una línea del resultado: qué se hace (o se ha hecho) con esa pieza. */
    function fila(f, tipo, ix) {
        var p = ix.pieza[f.id], texto;
        if (tipo === 'poner') {
            if (!f.aqui) texto = 'Añadida';
            else texto = f.dif ? 'Copias corregidas: ' + f.aqui + ' → ' + f.chitu : '';
            if (f.version) texto += (texto ? ' · ' : '') + 'Versión corregida: ' + f.version.map(vNum).join(' y ');
            if (f.trozos) texto += '. Sus trozos no salen iguales (' + trozosTexto(f) + '): mira las copias';
        } else if (tipo === 'quitar') {
            texto = 'Quitada: no está en Chitubox';
        } else if (f.trozos) {
            texto = 'No la toco: sus trozos no salen iguales (' + trozosTexto(f) + ')';
        } else if (!f.chitu) {
            texto = 'No la encuentro en Chitubox, pero quedan objetos sin reconocer: no la quito';
        } else {
            texto = 'No la toco: es una línea solo de partes sueltas';
        }
        return { foto: p && p.foto, nombre: nombrePieza(p), texto: texto, id: f.id, dudoso: f.dudoso, aviso: !!f.trozos, aqui: f.aqui, chitu: f.trozos && tipo === 'mirar' ? '?' : f.chitu, mirar: tipo === 'mirar' };
    }

    function filasDe(plan, ix) {
        return [].concat(
            plan.mirar.map(function (f) { return fila(f, 'mirar', ix); }),
            plan.poner.map(function (f) { return fila(f, 'poner', ix); }),
            plan.quitar.map(function (f) { return fila(f, 'quitar', ix); })
        );
    }

    function tabla(filas) {
        var t = el('div', 'bt-chi-t');
        ['', 'Antes', 'Chitubox', 'Pieza'].forEach(function (h, i) { t.append(el('span', 'h' + (i < 3 ? ' c' : ''), h)); });
        filas.forEach(function (f) {
            var n = el('span', 'n');
            n.append(el('b', '', f.nombre), el('small', f.mirar ? 'e-warn' : '', f.texto));
            if (f.dudoso) n.append(el('small', 'e-warn', 'Nombre recortado, comprueba que es esta: «' + f.dudoso + '»'));
            t.append(foto(f.foto), el('span', 'c fv-mono', String(f.aqui)), el('span', 'c fv-mono', String(f.chitu)), n);
        });
        return t;
    }

    function cajaSueltos(sueltos) {
        var s = el('div', 'bt-chi-s');
        s.append(el('p', 'e-warn', 'No sé qué pieza son estos objetos. Añádelos tú si hacen falta:'));
        Object.keys(sueltos).forEach(function (n) {
            var l = el('div');
            l.append(el('span', 'fv-mono', String(sueltos[n])), el('span', '', n));
            s.append(l);
        });
        return s;
    }

    function estado(cambios, mirar, sueltos) {
        if (cambios) return ['e-warn', cambios + (cambios === 1 ? ' cambio' : ' cambios')];
        if (mirar || sueltos) return ['e-warn', 'Queda algo por mirar'];
        return ['e-ok', 'Igual que en Chitubox'];
    }

    function pintarPlaca(r, plan, ix) {
        var sec = el('div', 'bt-chi-p'), cab = el('div', 'bt-chi-c');
        var e = estado(plan.poner.length + plan.quitar.length, plan.mirar.length, Object.keys(r.sueltos).length);
        cab.append(el('b', '', r.placa.nombre), el('span', 'fv-estado ' + e[0], e[1]), el('span', 't3', r.iguales + ' ya estaban bien'));
        sec.append(cab);
        if (r.placa.alta && plan.poner.length + plan.quitar.length) {
            sec.append(el('p', 'e-warn', 'Ya está dada de alta: al corregirla cambia también el stock. Si después hiciste un recuento, puede que ya esté cuadrado.'));
        }
        // Aún no se ha hecho nada: en presente.
        var filas = filasDe(plan, ix);
        filas.forEach(function (f) {
            f.texto = f.texto.replace(/^Añadida/, 'Se añade').replace(/^Quitada/, 'Se quita').replace('Copias corregidas', 'Copias').replace('Versión corregida', 'Versión');
        });
        if (filas.length) sec.append(tabla(filas));
        if (Object.keys(r.sueltos).length) sec.append(cajaSueltos(r.sueltos));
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

    async function enviar(url, campos) {
        var cuerpo = new FormData();
        cuerpo.append(caja.dataset.csrfName, caja.dataset.csrfHash);
        Object.keys(campos).forEach(function (k) { cuerpo.append(k, JSON.stringify(campos[k])); });
        var resp = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: cuerpo });
        var d = await resp.json().catch(function () { return null; });
        if (!resp.ok || !d || !d.ok) throw new Error((d && d.mensaje) || 'No se ha podido guardar. Recarga la página y prueba otra vez.');
        return d;
    }

    function hechos() {
        try { return JSON.parse(sessionStorage.getItem(GUARDADO)) || {}; } catch (e) { return {}; }
    }
    function guardarHechos(h) {
        try { sessionStorage.setItem(GUARDADO, JSON.stringify(h)); } catch (e) { /* sin resumen, pero la placa ya está puesta */ }
    }

    async function aplicar(partes, ix) {
        mensaje('Poniendo la placa como en Chitubox…');
        var limpio = nombreFichero.replace(/\.ctp$/i, '').replace(/ *\(\d+\)$/, '');
        var d = await enviar(caja.dataset.urlPoner, { placas: partes.map(function (p, i) {
            return {
                id: p.r.placa.id,
                nombre: limpio + (partes.length > 1 ? ' · ' + (i + 1) : ''),
                lineas: [].concat.apply([], p.plan.poner.map(function (f) {
                    return f.lineas.map(function (l) { return { variante_id: f.id, version: l.version, cantidad: l.cantidad }; });
                })),
                quitar: p.plan.quitar.map(function (f) { return f.id; })
            };
        }) });

        var h = hechos();
        d.placas.forEach(function (hecha, i) {
            var p = partes[i], filas = filasDe(p.plan, ix);
            filas.forEach(function (f) {
                if (hecha.conservadas.indexOf(f.id) >= 0) {
                    f.mirar = true;
                    f.texto = 'Tiene notas, fallidas, partes o capturas apuntadas y no la borro: quítala tú si sobra';
                } else if (hecha.sin_version.indexOf(f.id) >= 0) {
                    f.mirar = true;
                    f.texto = 'No la he podido añadir: no tiene ninguna versión para imprimir';
                }
            });
            h[hecha.id] = {
                fichero: nombreFichero, nueva: hecha.nueva, antes: hecha.antes, filas: filas, sueltos: p.r.sueltos,
                otras: d.placas.filter(function (o) { return o !== hecha; }).map(function (o) { return { id: o.id, nombre: o.nombre }; })
            };
        });
        guardarHechos(h);

        var ir = PLACA && d.placas.some(function (p) { return p.id === PLACA; }) ? PLACA : d.placas[0].id;
        if (ir === PLACA) location.reload();
        else location.href = caja.dataset.urlPlaca.replace('/0/', '/' + ir + '/');
    }

    /** Al volver a cargar la bitácora: lo que se ha hecho, y cómo deshacerlo. */
    function pintarHecho(h) {
        var cab = el('div', 'bt-chi-c'), mirar = h.filas.filter(function (f) { return f.mirar; }).length;
        var haySueltos = Object.keys(h.sueltos).length > 0;
        cab.append(el('b', '', h.nueva ? 'Placa creada con lo que hay en Chitubox' : 'Placa puesta como en Chitubox'));
        cab.append(el('span', 'fv-estado ' + (mirar || haySueltos ? 'e-warn' : 'e-ok'), mirar || haySueltos ? 'Queda algo por mirar' : 'Todo reconocido'));
        cab.append(el('span', 't3', h.fichero));
        if (!h.nueva) {
            cab.append(boton('fv-link', 'Deshacer', function () {
                mensaje('Deshaciendo…');
                esperarGuardado().then(function () { return enviar(caja.dataset.urlDeshacer, { antes: h.antes }); })
                    .then(function () { location.reload(); }, function (e) { mensaje(e.message, true); });
            }));
        }
        var piezas = [cab];
        // En una placa recién creada, lo añadido ya es la lista de debajo.
        var filas = h.filas.filter(function (f) { return !h.nueva || f.mirar || f.dudoso || f.aviso; });
        if (filas.length) piezas.push(tabla(filas));
        if (haySueltos) piezas.push(cajaSueltos(h.sueltos));
        h.otras.forEach(function (o) {
            var a = el('a', 'fv-link', 'Ver también «' + o.nombre + '», del mismo fichero');
            a.href = caja.dataset.urlPlaca.replace('/0/', '/' + o.id + '/');
            piezas.push(a);
        });
        caja.hidden = false;
        caja.replaceChildren.apply(caja, piezas);
    }

    function elegir(placas) {
        var div = el('div', 'bt-chi-e');
        elegidas.forEach(function (id, i) {
            var campo = el('label', 'bt-campo'), sel = el('select', 'bt-ed');
            campo.append(el('span', 'bt-lbl', elegidas.length > 1 ? (i ? 'Placa derecha' : 'Placa izquierda') + ' en Chitubox' : 'Es la placa'));
            sel.add(new Option('Crear placa nueva', 0, false, id === 0));
            if (elegidas.length > 1) sel.add(new Option('No tocar esta mitad', -1, false, id === -1));
            placas.forEach(function (p) { sel.add(new Option(p.nombre, p.id, false, p.id === id)); });
            sel.addEventListener('change', function () { elegidas[i] = Number(sel.value); aMano = true; lanzar(); });
            campo.append(sel);
            div.append(campo);
        });
        return div;
    }

    async function repasar() {
        await esperarGuardado();
        var numero = numeroDe(nombreFichero);
        var resp = await fetch(caja.dataset.url + (!PLACA && numero ? '?cerca=' + numero : ''), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        var d = await resp.json().catch(function () { return null; });
        if (!resp.ok || !d || !d.ok) throw new Error('No he podido pedir las piezas de la placa. Recarga la página y prueba otra vez.');

        var ix = indice(d.catalogo);
        var porId = function (id) { return d.placas.find(function (p) { return p.id === id; }); };
        var actual = PLACA ? porId(PLACA) : null;
        var conteos = grupos.map(function (g) { return contar(g, ix); });
        if (!conteos.some(function (c) { return Object.keys(c.piezas).length; })) {
            caja.hidden = false;
            caja.replaceChildren(el('p', 'e-bad', 'No reconozco ninguna pieza en ' + nombreFichero + '. No he cambiado nada.'), cajaSueltos(Object.assign.apply(null, [{}].concat(conteos.map(function (c) { return c.sueltos; })))));
            return;
        }

        elegidas = elegidas || destinos(conteos, d.placas, actual, numero, ix);
        var partes = [];
        elegidas.forEach(function (id, i) {
            if (id < 0) return;
            var r = comparar(porId(id) || { id: 0, nombre: 'Placa nueva', alta: false, lineas: [] }, conteos[i], ix);
            partes.push({ r: r, plan: planear(r) });
        });
        var repetida = elegidas.length > 1 && elegidas[0] > 0 && elegidas[0] === elegidas[1];
        var cambios = partes.reduce(function (s, p) { return s + p.plan.poner.length + p.plan.quitar.length; }, 0);

        // Del tirón, salvo que haya riesgo de tocar la placa que no es o el stock.
        var dudas = aMano ? [] : motivos(conteos, d.placas, actual, elegidas, numero, ix);
        if (cambios && !dudas.length && !aMano && !repetida) return aplicar(partes, ix);

        var piezas = [], cab = el('div', 'bt-chi-c');
        cab.append(el('span', 't3', nombreFichero));
        piezas.push(cab);
        dudas.forEach(function (t) { piezas.push(el('p', 'e-warn', t)); });
        if (elegidas.length > 1 || !PLACA) piezas.push(elegir(d.placas));
        if (repetida) {
            piezas.push(el('p', 'e-bad', 'Has elegido la misma placa en los dos lados.'));
        } else {
            partes.forEach(function (p) { piezas.push(pintarPlaca(p.r, p.plan, ix)); });
            var vacia = partes.some(function (p) { return !p.r.placa.id && !p.plan.poner.length; });
            if (cambios && !vacia) {
                var acc = el('div', 'bt-acc'), nuevas = partes.every(function (p) { return !p.r.placa.id; });
                acc.append(boton('fv-btn fv-btn-pri', nuevas ? 'Crear' : 'Dejarlo como en Chitubox', function () {
                    aplicar(partes, ix).catch(function (e) { mensaje(e.message, true); });
                }));
                piezas.push(acc);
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
            aMano = false;
            grupos = separar(await leer(f));
        } catch (e) {
            mensaje(e.message, true);
            return;
        }
        lanzar();
    });

    if (PLACA) {
        var todos = hechos(), hecho = todos[PLACA];
        if (hecho) {
            delete todos[PLACA];
            guardarHechos(todos);
            pintarHecho(hecho);
            caja.closest('section').scrollIntoView();
        }
    }
})(typeof window !== 'undefined' ? window : globalThis);
