/*
 * Apuntar un albarán en borrador. La cantidad cambia al tocar y se guarda
 * sola un instante después: se manda la cantidad final de cada pieza y
 * origen, así que repetir un envío no descuadra. Nada se mueve al actuar.
 */
(function () {
    'use strict';
    var cfg = window.AB, raiz = document.getElementById('albaran');
    if (!cfg || !raiz) return;

    var $ = function (s, d) { return (d || raiz).querySelector(s); };
    var $$ = function (s, d) { return Array.prototype.slice.call((d || raiz).querySelectorAll(s)); };
    var main = $('[data-ab-main]'), lista = $('[data-ab-lista]'), lado = $('[data-ab-lleva]'), barra = $('[data-ab-barra]'),
        buscar = $('[data-ab-buscar]'), toast = $('[data-ab-toast]'), fotoFija = $('[data-ab-fotofija]');
    var modal = document.getElementById('modalConfirmarAlbaran');
    var ancha = window.matchMedia('(min-width: 1100px)');
    var ORIGENES = ['pedido', 'ultimas', 'impresas', 'hueco'];
    var NOMBRE = { impresas: 'Pendientes', pedido: 'Pedido', ultimas: 'Últimas', hueco: 'Estuches' };
    var CLASE = { impresas: 'pen', pedido: 'ped', ultimas: 'ult', hueco: 'hue' };
    var TITULO = { impresas: 'Caja de pendientes', pedido: 'Caja de pedido', ultimas: 'Últimas impresas', hueco: 'En los estuches', lleva: 'Se lleva' };
    var MAX_BUSCAR = 60;

    var piezas = {}, lineas = {}, servidor = {}, sucias = {}, porEnviar = {}, enCurso = 0, fallo = false;
    var sueltas = [], otros = {}, en = {};
    var filas = [], filasLado = {}, elegida = null, origenDe = {}, tab = 'impresas';
    var cola = Promise.resolve(), espera = 0, undo = null, reloj = 0;

    cfg.piezas.forEach(function (p) {
        p.busca = plano([p.nombre, p.sku, p.hueco].join(' '));
        piezas[p.id] = p;
    });

    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function plano(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function poner(el, html) { if (el._html !== html) { el.innerHTML = html; el._html = html; } }
    function leer(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function guardar(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* sin almacenamiento */ } }

    var clave = function (v, o) { return v + '|' + o; };
    var lleva = function (v, o) { return lineas[clave(v, o)] || 0; };
    var hay = function (v, o) { return (en[v] && en[v][o]) || 0; };
    var enOtros = function (v, o) { return otros[clave(v, o)] || 0; };
    // Lo que se puede llevar sin pisar lo apuntado en otro borrador.
    var libres = function (v, o) { return Math.max(0, hay(v, o) - enOtros(v, o)); };

    /* ---------- servidor ---------- */

    function recibir(e) {
        servidor = {};
        e.lineas.forEach(function (l) { servidor[clave(l.v, l.o)] = l.n; });
        sueltas = e.sueltas;
        otros = e.otros;
        Object.keys(e.en).forEach(function (v) { en[v] = e.en[v]; });
        mezclar();
    }

    // Lo del servidor, con lo tocado aquí que aún no ha confirmado encima.
    function mezclar() { lineas = Object.assign({}, servidor, sucias); }

    function pedir(campos, enviadas) {
        enCurso++;
        cola = cola.then(function () {
            var cuerpo = new FormData();
            cuerpo.append(cfg.csrf[0], cfg.csrf[1]);
            Object.keys(campos).forEach(function (k) { cuerpo.append(k, campos[k]); });
            return fetch(cfg.url, { method: 'POST', body: cuerpo, credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) {
                    return r.json().catch(function () { throw new Error('El servidor no ha respondido bien. Recarga la página para ver cómo ha quedado.'); });
                }, function () { throw new Error('Sin conexión: lo último no se ha guardado. Recarga la página para comprobarlo.'); });
        }).then(function (r) {
            soltarSucias(enviadas);
            if (r.estado) recibir(r.estado);
            if (!r.ok) throw new Error(r.mensaje || 'No se ha podido guardar.');
            fallo = false;
        }).catch(function (e) {
            fallo = true;
            soltarSucias(enviadas);
            mezclar();
            avisar(e.message, null, true);
        }).then(function () { enCurso--; pintar(); });
        return cola;
    }

    function soltarSucias(enviadas) {
        Object.keys(enviadas || {}).forEach(function (k) {
            if (!porEnviar[k] && sucias[k] === enviadas[k]) delete sucias[k];
        });
    }

    function enviarYa() {
        clearTimeout(espera);
        espera = 0;
        var claves = Object.keys(porEnviar), enviadas = {};
        if (!claves.length) return cola;
        porEnviar = {};
        return pedir({ cambios: JSON.stringify(claves.map(function (k) {
            var p = k.split('|');
            enviadas[k] = sucias[k];
            return [parseInt(p[0], 10), p[1], sucias[k]];
        })) }, enviadas);
    }

    /* cambios: { 'vid|origen': cantidad }. mensaje: solo si se ofrece deshacer. */
    function fijar(cambios, mensaje) {
        var antes = {};
        Object.keys(cambios).forEach(function (k) {
            antes[k] = lineas[k] || 0;
            lineas[k] = sucias[k] = cambios[k];
            porEnviar[k] = true;
        });
        clearTimeout(espera);
        espera = setTimeout(enviarYa, 350);
        pintar();
        if (mensaje) avisar(mensaje, antes);
    }

    function avisar(texto, deshacer, error) {
        undo = deshacer || null;
        $('span', toast).textContent = texto;
        $('button', toast).hidden = !undo;
        toast.classList.toggle('error', !!error);
        toast.hidden = false;
        clearTimeout(reloj);
        reloj = setTimeout(function () { toast.hidden = true; }, undo ? 8000 : 7000);
    }

    /* ---------- una pieza ---------- */

    function foto(p) {
        return p.img ? '<a class="cr-foto" href="' + esc(p.imgG) + '" data-foto-grande title="Ver en grande"><img src="' + esc(p.img) + '" alt="" loading="lazy"></a>'
            : '<span class="cr-foto"><i class="bi bi-image"></i></span>';
    }
    function nombre(p) { return '<div class="cr-t"><a class="cr-nom" href="' + esc(cfg.pieza + '/' + p.id) + '">' + esc(p.nombre) + '</a></div>'; }
    function controles() {
        return '<div class="cr-ctl"><div class="cr-paso"><button type="button" data-h="menos" aria-label="Una menos"><i class="bi bi-dash-lg"></i></button>'
            + '<output></output><button type="button" data-h="mas" aria-label="Una más"><i class="bi bi-plus-lg"></i></button></div>'
            + '<span class="ab-de"></span><button type="button" class="cr-todas" data-h="todas">Todas</button></div>';
    }

    // De dónde sale si hay varios sitios: lo tocado, lo ya apuntado o la primera caja con unidades.
    function origen(t) {
        if (!t.multi) return t.o;
        return origenDe[t.v]
            || ORIGENES.filter(function (o) { return lleva(t.v, o) > 0; })[0]
            || ORIGENES.filter(function (o) { return hay(t.v, o) > 0; })[0] || 'hueco';
    }

    function sitios(t, o) {
        var p = piezas[t.v], donde = ORIGENES.filter(function (x) { return x === o || hay(t.v, x) > 0 || lleva(t.v, x) > 0; });
        var elegir = t.multi && donde.length > 1;
        var html = donde.map(function (x) {
            var n = lleva(t.v, x), clase = CLASE[x] + (x === o && donde.length > 1 ? ' aqui' : ''),
                txt = (x === 'hueco' ? esc(p.hueco || 'Sin hueco') : NOMBRE[x]) + ' <b>' + hay(t.v, x) + '</b>' + (n && x !== o ? ' · van ' + n : '');
            return elegir ? '<button type="button" class="' + clase + '" data-h="origen" data-o="' + x + '" aria-pressed="' + (x === o) + '">' + txt + '</button>'
                : '<span class="' + clase + '">' + txt + '</span>';
        }).join('');
        if (lleva(t.v, o) > hay(t.v, o)) html += '<span class="falta">Solo constan ' + hay(t.v, o) + '</span>';
        if (enOtros(t.v, o)) html += '<span class="falta">' + enOtros(t.v, o) + ' en otro borrador</span>';
        return html;
    }

    function pintarPieza(el, t) {
        var o = origen(t), n = lleva(t.v, o), h = hay(t.v, o), l = libres(t.v, o);
        el.classList.toggle('dentro', n > 0);
        poner($('.cr-sub', el), sitios(t, o));
        $('output', el).textContent = n;
        $('.ab-de', el).textContent = 'de ' + h;
        $('[data-h=menos]', el).disabled = n < 1;
        $('[data-h=todas]', el).disabled = n >= l;
        var cuenta = $('.cr-n', el);
        if (cuenta) poner(cuenta, n ? n + '<small> de ' + h + '</small>' : String(h));
        if (t.lleva) el.classList.toggle('cero', n < 1);
    }

    function crear(v, o, opciones) {
        var el = document.createElement('div'), t = Object.assign({ el: el, v: v, o: o }, opciones);
        el.className = 'cr-f';
        el.innerHTML = foto(piezas[v]) + nombre(piezas[v]) + '<span class="cr-n"></span>' + controles() + '<div class="cr-sub"></div>';
        el._t = t;
        pintarPieza(el, t);
        return t;
    }

    function suelta(s) {
        return '<div class="cr-f"><span class="cr-foto"><i class="bi bi-question-lg"></i></span><div class="cr-t"><span class="cr-nom">' + esc(s.nombre) + '</span></div>'
            + '<b>' + s.n + '</b><button type="button" class="fv-btn fv-btn-sm" data-h="suelta" data-id="' + s.id + '">Quitar</button>'
            + '<div class="cr-sub"><span class="falta">Sin pieza: quítala para poder confirmar</span></div></div>';
    }

    /* ---------- listas ---------- */

    // Las del albarán, la última apuntada arriba.
    function clavesLleva() { return Object.keys(lineas).filter(function (k) { return lineas[k] > 0 && piezas[k.split('|')[0]]; }).reverse(); }

    function encontradas(texto) {
        var terminos = texto.split(/\s+/), codigo = texto.replace(/\s+/g, '');
        var puntos = function (p) {
            return (p.hueco && plano(p.hueco).replace(/\s+/g, '') === codigo ? 4 : 0)
                + (ORIGENES.some(function (o) { return hay(p.id, o) > 0; }) ? 1 : 0);
        };
        return cfg.piezas.filter(function (p) {
            return terminos.every(function (x) { return p.busca.indexOf(x) !== -1; }) || (p.hueco && plano(p.hueco).replace(/\s+/g, '') === codigo);
        }).map(function (p) { return [p, puntos(p)]; })
            .sort(function (a, b) { return b[1] - a[1] || a[0].nombre.localeCompare(b[0].nombre, 'es'); })
            .map(function (x) { return x[0]; });
    }

    // Se rehace solo al cambiar de pestaña o de búsqueda; al apuntar, se repinta en el sitio.
    function listar() {
        var texto = plano(buscar.value.trim()), trozos = document.createDocumentFragment(), nada = '', titulo, boton = $('[data-h=caja]');
        filas = [];
        origenDe = {};
        elegida = null;
        var meter = function (t) { filas.push(t); trozos.appendChild(t.el); };

        if (texto) {
            var res = encontradas(texto);
            titulo = res.length + (res.length === 1 ? ' pieza' : ' piezas');
            res.slice(0, MAX_BUSCAR).forEach(function (p) { meter(crear(p.id, null, { multi: true })); });
            nada = res.length ? (res.length > MAX_BUSCAR ? 'Se ven las ' + MAX_BUSCAR + ' primeras: escribe algo más.' : '') : 'Nada coincide.';
        } else if (tab === 'lleva') {
            titulo = TITULO.lleva;
            clavesLleva().forEach(function (k) { var p = k.split('|'); meter(crear(+p[0], p[1], { lleva: true })); });
            nada = filas.length || sueltas.length ? '' : 'Todavía nada.';
        } else {
            titulo = TITULO[tab];
            var estuche;
            var aqui = cfg.piezas.filter(function (p) { return hay(p.id, tab) > 0 || lleva(p.id, tab) > 0; });
            if (tab !== 'hueco') aqui.sort(function (a, b) { return a.nombre.localeCompare(b.nombre, 'es'); });
            aqui.forEach(function (p) {
                if (tab === 'hueco' && p.estuche !== estuche) {
                    estuche = p.estuche;
                    var sep = document.createElement('div');
                    sep.className = 'ab-sep';
                    sep.textContent = estuche ? 'Estuche ' + estuche : 'Sin hueco';
                    trozos.appendChild(sep);
                }
                meter(crear(p.id, tab));
            });
            nada = filas.length ? '' : 'Vacía.';
        }

        lista.replaceChildren(trozos);
        if (!texto && tab === 'lleva') lista.insertAdjacentHTML('beforeend', sueltas.map(suelta).join(''));
        $('[data-ab-titulo]').textContent = titulo;
        $('[data-ab-nada]').textContent = nada;
        $('[data-ab-nada]').hidden = !nada;
        boton.hidden = !!texto || tab === 'lleva' || tab === 'hueco';
        $$('[data-tab]').forEach(function (b) { b.setAttribute('aria-pressed', !texto && b.dataset.tab === tab); });
        pintar();
    }

    function pintarLado() {
        clavesLleva().reverse().forEach(function (k) {
            if (filasLado[k]) return;
            var p = k.split('|');
            filasLado[k] = crear(+p[0], p[1], { lleva: true });
            lado.insertBefore(filasLado[k].el, lado.firstChild);
            lado.scrollTop = 0;
        });
        Object.keys(filasLado).forEach(function (k) { pintarPieza(filasLado[k].el, filasLado[k]); });
        var cola = $('.ab-sueltas', lado);
        if (!cola) { cola = document.createElement('div'); cola.className = 'ab-sueltas'; lado.appendChild(cola); }
        poner(cola, sueltas.map(suelta).join(''));
        $('[data-ab-lleva-nada]').hidden = Object.keys(filasLado).length > 0 || sueltas.length > 0;
    }

    function totales() {
        var c = clavesLleva(), ids = {}, uds = 0;
        c.forEach(function (k) { ids[k.split('|')[0]] = 1; uds += lineas[k]; });
        return { piezas: Object.keys(ids).length, uds: uds };
    }

    function pintar() {
        filas.forEach(function (t) { pintarPieza(t.el, t); });
        pintarLado();

        var tot = totales(), pendiente = Object.keys(porEnviar).length > 0 || enCurso > 0;
        $$('[data-ab-cuenta]').forEach(function (s) {
            poner(s, '<b>' + tot.piezas + '</b> ' + (tot.piezas === 1 ? 'pieza' : 'piezas') + ' · <b>' + tot.uds + '</b> ud.' + (pendiente ? ' · guardando…' : (fallo ? ' · sin guardar lo último' : '')));
        });
        $$('[data-h=confirmar]').forEach(function (b) { b.disabled = tot.uds < 1 || sueltas.length > 0; });

        var uds = { impresas: 0, pedido: 0, ultimas: 0, hueco: 0 };
        cfg.piezas.forEach(function (p) { ORIGENES.forEach(function (o) { uds[o] += Math.max(0, hay(p.id, o)); }); });
        $$('[data-tab]').forEach(function (b) { $('b', b).textContent = b.dataset.tab === 'lleva' ? tot.uds : uds[b.dataset.tab]; });
        var texto = !!buscar.value.trim();
        $('[data-ab-uds]').textContent = texto ? '' : (tab === 'lleva' ? tot.uds : uds[tab]) + ' ud.';
        $('[data-h=caja]').disabled = !filas.some(function (t) { return t.o && lleva(t.v, t.o) < libres(t.v, t.o); });
        pintarBarra();
    }

    /* ---------- barra de la pieza elegida ---------- */

    function conBarra() { return main.dataset.vista === 'fotos' || !ancha.matches; }

    function pintarBarra() {
        if (elegida && !conBarra()) elegida = null;
        filas.forEach(function (t) { t.el.classList.toggle('elegida', t === elegida); });
        barra.hidden = !elegida;
        raiz.classList.toggle('con-barra', !!elegida);
        if (!elegida) return;
        if (barra._t !== elegida) {
            barra._t = elegida;
            barra.innerHTML = '<div class="cr-bcab">' + foto(piezas[elegida.v]) + nombre(piezas[elegida.v])
                + '<button type="button" class="cr-cerrar" data-h="cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div><div class="cr-sub"></div>' + controles();
        }
        pintarPieza(barra, elegida);
        barra.classList.remove('cero');
    }

    /* ---------- toques ---------- */

    function deQuien(el) {
        var z = el.closest('.cr-f, [data-ab-barra]');
        return z ? z._t : null;
    }
    function paso(t, d) {
        var o = origen(t), k = clave(t.v, o), n = Math.max(0, lleva(t.v, o) + d), c = {};
        // El origen usado se queda, aunque la cantidad vuelva a 0.
        if (t.multi) origenDe[t.v] = o;
        c[k] = n;
        fijar(c);
    }

    // Mantener pulsado sigue sumando, pero se para en lo que hay.
    var repetir = 0, repetido = false;
    function soltar() { clearTimeout(repetir); clearInterval(repetir); repetir = 0; }
    raiz.addEventListener('pointerdown', function (e) {
        var b = e.target.closest('[data-h=menos], [data-h=mas]');
        repetido = false;
        if (!b || b.disabled || e.button > 0) return;
        var t = deQuien(b), d = b.dataset.h === 'mas' ? 1 : -1;
        soltar();
        repetir = setTimeout(function () {
            repetido = true;
            repetir = setInterval(function () {
                var o = origen(t);
                if (d > 0 ? lleva(t.v, o) >= libres(t.v, o) : lleva(t.v, o) < 1) soltar(); else paso(t, d);
            }, 90);
        }, 400);
    });
    ['pointerup', 'pointercancel', 'blur'].forEach(function (ev) { window.addEventListener(ev, soltar); });
    raiz.addEventListener('contextmenu', function (e) { if (e.target.closest('.cr-paso')) e.preventDefault(); });

    // En captura: con barra, tocar la fila entera la elige (ni foto ni enlace).
    lista.addEventListener('click', function (e) {
        var fila = e.target.closest('.cr-f');
        if (!fila || !fila._t || !conBarra()) return;
        e.preventDefault();
        e.stopPropagation();
        elegida = elegida === fila._t ? null : fila._t;
        pintarBarra();
    }, true);

    raiz.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.tab) { buscar.value = ''; ponerTab(b.dataset.tab); return; }
        var t = deQuien(b), c = {};
        switch (b.dataset.h) {
            case 'menos':
            case 'mas':
                if (repetido) { repetido = false; break; }
                paso(t, b.dataset.h === 'mas' ? 1 : -1);
                break;
            case 'todas':
                var o = origen(t), n = libres(t.v, o);
                if (t.multi) origenDe[t.v] = o;
                c[clave(t.v, o)] = n;
                fijar(c, 'Se lleva las ' + n);
                break;
            case 'origen': origenDe[t.v] = b.dataset.o; pintar(); break;
            case 'caja':
                var uds = 0;
                filas.forEach(function (f) {
                    var mas = libres(f.v, f.o) - lleva(f.v, f.o);
                    if (mas > 0) { c[clave(f.v, f.o)] = libres(f.v, f.o); uds += mas; }
                });
                if (uds) fijar(c, uds + ' ud. de ' + NOMBRE[tab] + ' añadidas');
                break;
            case 'suelta': pedir({ suelta: b.dataset.id }).then(function () { if (tab === 'lleva') listar(); }); break;
            case 'vista': ponerVista(main.dataset.vista === 'lista' ? 'fotos' : 'lista'); break;
            case 'cerrar': elegida = null; pintarBarra(); break;
            case 'undo': if (undo) { var que = undo; undo = null; toast.hidden = true; fijar(que); } break;
            case 'foto': ponerFoto(fotoFija.hidden); break;
            case 'confirmar': abrirConfirmar(); break;
        }
    });

    var teclea = 0;
    buscar.addEventListener('input', function () { clearTimeout(teclea); teclea = setTimeout(listar, 120); });
    ancha.addEventListener('change', function () {
        if (ancha.matches) { ponerFoto(false); if (tab === 'lleva') ponerTab('impresas'); }
        pintarBarra();
    });

    function ponerTab(t) {
        tab = t;
        guardar('piezas_albaran_tab', t);
        listar();
        // Si ya se había bajado, el principio de la lista nueva, justo bajo los mandos.
        var mandos = $('.ab-mandos'), falta = $('.ab-caja').getBoundingClientRect().top - mandos.getBoundingClientRect().bottom;
        if (falta < 0) window.scrollBy(0, falta - 8);
    }
    function ponerVista(v) {
        main.dataset.vista = v;
        $('[data-h=vista]').innerHTML = v === 'lista' ? '<i class="bi bi-grid-3x3-gap"></i> Fotos' : '<i class="bi bi-list-ul"></i> Lista';
        guardar('piezas_albaran_vista', v);
        pintarBarra();
    }
    // La foto empuja la página: se compensa para que lo que se miraba no se mueva.
    function ponerFoto(ver) {
        if (!fotoFija || fotoFija.hidden === !ver) return;
        var mandos = $('.ab-caja'), antes = mandos.getBoundingClientRect().top;
        fotoFija.hidden = !ver;
        raiz.classList.toggle('con-foto', ver);
        $('.ab-bfoto').setAttribute('aria-pressed', ver);
        if (window.scrollY > 0) window.scrollBy(0, mandos.getBoundingClientRect().top - antes);
    }

    /* ---------- confirmar ---------- */

    function abrirConfirmar() {
        enviarYa();
        // Vacío: solo para tener el stock al día antes de avisar de lo que falta.
        pedir({ cambios: '[]' }).then(function () {
            if (fallo) return;
            var tot = totales(), avisos = clavesLleva().map(function (k) {
                var p = k.split('|'), v = +p[0], o = p[1], n = lineas[k], h = hay(v, o), x = enOtros(v, o);
                if (n <= h - x) return '';
                return '<li><b>' + esc(piezas[v].nombre) + '</b> · ' + (o === 'hueco' ? esc(piezas[v].hueco || 'sin hueco') : NOMBRE[o]) + ': se lleva ' + n + ' y constan ' + h + (x ? ' (' + x + ' en otro borrador)' : '') + '</li>';
            }).filter(Boolean);
            $('[data-ab-confirma]', modal).innerHTML = '<p>Salen del inventario <b>' + tot.uds + ' ud.</b> de ' + tot.piezas + (tot.piezas === 1 ? ' pieza.' : ' piezas.') + '</p>'
                + (avisos.length ? '<div class="alert alert-warning mb-0"><b>Revisa esto antes:</b><ul class="mb-1 ps-3">' + avisos.join('') + '</ul>Puedes confirmar igualmente si es lo que ha salido.</div>' : '');
            $('[type=submit]', modal).disabled = false;
            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        });
    }
    $('form', modal).addEventListener('submit', function () { $('[type=submit]', modal).disabled = true; });

    // Al salir con algo recién tocado, se manda ya; al volver atrás, datos frescos.
    window.addEventListener('pagehide', function () {
        if (Object.keys(porEnviar).length || enCurso) try { sessionStorage.setItem('piezas_albaran_salida', cfg.id); } catch (e) { /* sin almacenamiento */ }
        enviarYa();
    });
    document.addEventListener('visibilitychange', function () { if (document.hidden) enviarYa(); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });

    recibir(cfg.estado);
    tab = leer('piezas_albaran_tab');
    if (!TITULO[tab] || (tab === 'lleva' && ancha.matches)) tab = 'impresas';
    ponerVista(leer('piezas_albaran_vista') === 'fotos' ? 'fotos' : 'lista');
    listar();
    // Se salió con algo guardándose: esta carga pudo leer lo de antes.
    try {
        if (sessionStorage.getItem('piezas_albaran_salida')) {
            sessionStorage.removeItem('piezas_albaran_salida');
            setTimeout(function () { pedir({ cambios: '[]' }); }, 300);
        }
    } catch (e) { /* sin almacenamiento */ }
})();
