/*
 * Pendientes y pedido con botones. Como piezas-ultimas.js: cada acción
 * devuelve el estado entero y las filas se repintan en su sitio; lo que se
 * vacía se apaga y no se quita hasta recargar, para que nada se mueva.
 */
(function () {
    'use strict';
    var cfg = window.CR, raiz = document.getElementById('cajasReparto');
    if (!cfg || !raiz) return;

    var $ = function (s, d) { return (d || raiz).querySelector(s); };
    var $$ = function (s, d) { return Array.prototype.slice.call((d || raiz).querySelectorAll(s)); };
    var barra = $('[data-cr-barra]'), toast = $('[data-cr-toast]'), buscar = $('[data-cr-buscar]'), selHueco = document.getElementById('crHueco');
    var ancha = window.matchMedia('(min-width: 1100px)');
    var OTRA = { impresas: 'pedido', pedido: 'impresas' }, NOMBRE = { impresas: 'Pendientes', pedido: 'Pedido' };

    var estado = cfg.estado, filas = {}, elegida = null, soloSin = false, arrancado = false;
    var cola = Promise.resolve(), undo = null, reloj = 0, pideHueco = null;

    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function plano(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function poner(el, html) { if (el._html !== html) { el.innerHTML = html; el._html = html; } }
    function leer(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
    function guardar(k, v) { try { localStorage.setItem(k, v); } catch (e) { /* sin almacenamiento */ } }

    /* ---------- servidor ---------- */

    function enviar(accion, datos, zonas) {
        zonas = (zonas || []).filter(Boolean);
        zonas.forEach(function (z) { z.classList.add('ocupada'); });
        var cuerpo = new FormData();
        cuerpo.append(cfg.csrf[0], cfg.csrf[1]);
        Object.keys(datos).forEach(function (k) { cuerpo.append(k, datos[k]); });
        cuerpo.append('vistas', Object.keys(filas).map(function (k) { return filas[k].f.vid; }).join(','));
        cola = cola.then(function () {
            return fetch(cfg.url + '/' + accion, { method: 'POST', body: cuerpo, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) {
                    return r.json().catch(function () { throw new Error('El servidor no ha respondido bien. Recarga la página para ver cómo ha quedado.'); });
                }, function () { throw new Error('Sin conexión. Recarga la página para comprobar si se ha guardado.'); })
                .then(function (r) {
                    if (r.estado) { estado = r.estado; pintar(); }
                    if (!r.ok) throw new Error(r.mensaje || 'No se ha podido guardar.');
                    if (window.PzHuecos && window.PzHuecos.refrescar) window.PzHuecos.refrescar();
                    avisar(r.mensaje, r.deshacer);
                });
        }).catch(function (e) { avisar(e.message, null, true); })
            .then(function () { zonas.forEach(function (z) { z.classList.remove('ocupada'); }); });
    }

    function avisar(texto, deshacer, error) {
        undo = deshacer && Object.keys(deshacer).length ? deshacer : null;
        $('span', toast).textContent = texto;
        $('button', toast).hidden = !undo;
        toast.classList.toggle('error', !!error);
        toast.hidden = false;
        clearTimeout(reloj);
        reloj = setTimeout(function () { toast.hidden = true; }, undo ? 10000 : (error ? 7000 : 2500));
    }

    /* ---------- pintar ---------- */

    function foto(f, enlace) {
        if (!f.img) return '<span class="cr-foto"><i class="bi bi-image"></i></span>';
        var img = '<img src="' + esc(f.img) + '" alt="" loading="lazy">';
        return enlace ? '<a class="cr-foto" href="' + esc(f.imgG) + '" data-foto-grande title="Ver en grande">' + img + '</a>' : '<span class="cr-foto">' + img + '</span>';
    }

    function controles() {
        return '<div class="cr-ctl"><div class="cr-paso"><button type="button" data-h="menos" aria-label="Una menos"><i class="bi bi-dash-lg"></i></button>'
            + '<output></output><button type="button" data-h="mas" aria-label="Una más"><i class="bi bi-plus-lg"></i></button></div>'
            + '<button type="button" class="cr-todas" data-h="todas">Todas</button>'
            + '<div class="cr-dest"><button type="button" data-h="mover" data-a="hueco"></button><button type="button" data-h="mover" data-a="caja"></button></div>'
            + '<button type="button" class="cr-rota" data-h="rota" title="Se ha roto una: la da de baja"><i class="bi bi-heartbreak"></i><span class="txt">Rota (1)</span></button></div>';
    }

    function pintarControles(caja, t) {
        var f = t.f, max = Math.max(1, f.n), otra = OTRA[f.caja];
        t.n = Math.min(max, Math.max(1, t.n));
        $('output', caja).textContent = t.n;
        $('[data-h=menos]', caja).disabled = t.n <= 1;
        $('[data-h=mas]', caja).disabled = t.n >= max;
        var h = $('[data-a=hueco]', caja), o = $('[data-a=caja]', caja);
        h.classList.toggle('sin', !f.hueco);
        h.title = f.hueco ? 'Guardar en su hueco' : 'No tiene hueco: elige uno';
        poner(h, '<i class="bi bi-geo-alt' + (f.hueco ? '-fill' : '') + '"></i>' + (f.hueco ? esc(f.hueco) : 'Hueco…'));
        o.className = 'a-' + otra;
        o.title = 'Pasar a la caja de ' + NOMBRE[otra].toLowerCase();
        poner(o, '<i class="bi ' + (otra === 'pedido' ? 'bi-bag-fill' : 'bi-box-seam-fill') + '"></i><span class="txt">' + NOMBRE[otra] + '</span>');
    }

    function sub(f) {
        // Cada sitio con las suyas: la suma es el total.
        var e = function (clase, txt, n) { return '<span class="' + clase + '">' + txt + (n === null ? '' : ' <b>' + n + '</b>') + '</span>'; };
        return e('tot', 'Total', f.en.total)
            + (f.hueco ? e('hue', esc(f.hueco), f.en.hueco) : e('sin', 'Sin hueco', f.en.hueco || null))
            + (f.en.impresas ? e('pen', 'Pendientes', f.en.impresas) : '')
            + (f.en.pedido ? e('ped', 'Pedido', f.en.pedido) : '')
            + (f.en.ultimas ? e('ult', 'Últimas', f.en.ultimas) : '');
    }

    function pintarFila(t, f) {
        if (f.n !== t.f.n) t.n = f.n;
        t.f = f;
        t.busca = plano([f.nombre, f.sku, f.hueco || 'sin hueco'].join(' '));
        t.el.classList.toggle('hecha', f.n === 0);
        poner($('.cr-sub', t.el), sub(f));
        poner($('.cr-n', t.el), String(f.n));
        $('.cr-n', t.el).classList.toggle('mal', f.n < 0);
        $('.cr-ctl', t.el).hidden = f.n < 0;
        pintarControles(t.el, t);
    }

    function pintar() {
        var vistas = {}, uds = { impresas: 0, pedido: 0 }, conHueco = { impresas: 0, pedido: 0 }, sin = 0;
        estado.filas.forEach(function (f) {
            vistas[f.k] = true;
            uds[f.caja] += f.n;
            if (f.n > 0) { if (f.hueco) conHueco[f.caja]++; else sin++; }
            var t = filas[f.k];
            if (!t) {
                var el = document.createElement('div');
                el.className = 'cr-f' + (arrancado ? ' nueva' : '');
                el.dataset.k = f.k;
                el.innerHTML = foto(f, true) + '<div class="cr-t"><a class="cr-nom" href="' + esc(cfg.pieza + '/' + f.vid) + '">' + esc(f.nombre) + '</a></div><span class="cr-n"></span>' + controles() + '<div class="cr-sub"></div>';
                t = filas[f.k] = { el: el, f: f, n: f.n };
                $('.cr-caja[data-caja=' + f.caja + '] .cr-lista').appendChild(el);
            }
            pintarFila(t, f);
        });
        Object.keys(filas).forEach(function (k) {
            if (vistas[k]) return;
            var f = filas[k].f, otra = estado.filas.filter(function (x) { return x.vid === f.vid; })[0] || (estado.stock || {})[f.vid] || f;
            pintarFila(filas[k], Object.assign({}, f, { n: 0, en: otra.en, hueco: otra.hueco }));
        });

        Object.keys(uds).forEach(function (c) {
            $('[data-cr-caja=' + c + '] b').textContent = uds[c];
            $('.cr-caja[data-caja=' + c + '] [data-cr-uds]').textContent = uds[c] + ' ud.';
            $('.cr-caja[data-caja=' + c + '] [data-h=todo]').dataset.hay = conHueco[c];
        });
        $('[data-cr-sin] b').textContent = sin;
        $('[data-cr-negativas]').hidden = estado.negativas < 1;
        $('[data-cr-neg-n]').textContent = estado.negativas + (estado.negativas === 1 ? ' pieza descuadrada' : ' piezas descuadradas');
        pintarHistorial();
        filtrar();
        arrancado = true;
    }

    function pintarHistorial() {
        var caja = $('[data-cr-historial]'), d = $('details', caja), abierto = d && d.open;
        poner(caja, !estado.traslados.length ? '' : '<details class="cr-hist fv-panel"><summary><i class="bi bi-clock-history"></i> Lo último que has movido</summary><div>'
            + estado.traslados.map(function (t) {
                return '<div' + (t.cuadre ? ' class="cuadre"' : '') + '><time>' + esc(t.hora) + '</time><span>' + esc(t.nombre) + ' · <b>' + t.n + '</b> · ' + esc(t.de) + ' → ' + esc(t.a) + (t.cuadre ? ' (cuadre)' : '') + '</span>'
                    + (t.cuadre ? '' : '<button type="button" data-h="deshacer-mov" data-id="' + t.id + '"><i class="bi bi-arrow-counterclockwise"></i> Deshacer</button>') + '</div>';
            }).join('') + '</div></details>');
        d = $('details', caja);
        if (d && abierto) d.open = true;
    }

    function filtrar() {
        var terminos = plano(buscar.value.trim()).split(/\s+/).filter(Boolean), hayFiltro = terminos.length > 0 || soloSin;
        Object.keys(filas).forEach(function (k) {
            var t = filas[k];
            t.el.hidden = !(terminos.every(function (x) { return t.busca.indexOf(x) !== -1; }) && (!soloSin || !t.f.hueco));
        });
        $$('.cr-caja').forEach(function (s) {
            var hay = $$('.cr-f', s).some(function (el) { return !el.hidden; }), nada = $('.cr-nada', s), todo = $('[data-h=todo]', s);
            nada.hidden = hay;
            nada.textContent = hayFiltro ? 'Nada coincide en esta caja.' : 'Vacía.';
            // Con la lista filtrada no se ve todo lo que movería.
            todo.disabled = hayFiltro || todo.dataset.hay === '0';
        });
        if (elegida && filas[elegida].el.hidden) elegida = null;
        pintarBarra();
    }

    /* ---------- barra de la pieza elegida ---------- */

    function conBarra() { return raiz.dataset.vista === 'fotos' || !ancha.matches; }

    function pintarBarra() {
        var t = elegida ? filas[elegida] : null;
        if (t && (t.f.n < 1 || !conBarra())) { elegida = null; t = null; }
        Object.keys(filas).forEach(function (k) { filas[k].el.classList.toggle('elegida', k === elegida); });
        barra.hidden = !t;
        raiz.classList.toggle('con-barra', !!t);
        if (!t) return;
        if (barra.dataset.k !== t.f.k) {
            barra.dataset.k = t.f.k;
            barra.innerHTML = '<div class="cr-bcab">' + foto(t.f, true) + '<div class="cr-t"><a class="cr-nom" href="' + esc(cfg.pieza + '/' + t.f.vid) + '">' + esc(t.f.nombre) + '</a></div>'
                + '<button type="button" class="cr-cerrar" data-h="cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div><div class="cr-sub"></div>' + controles();
            // Rota, junto a la cantidad; los destinos, debajo a lo ancho.
            var ctl = $('.cr-ctl', barra);
            ctl.insertBefore($('.cr-rota', ctl), $('.cr-dest', ctl));
        }
        poner($('.cr-sub', barra), sub(t.f));
        pintarControles(barra, t);
    }

    /* ---------- toques ---------- */

    function tarjetaDe(el) {
        var z = el.closest('.cr-f, .cr-barra');
        return z ? filas[z.dataset.k] : null;
    }
    function cambiar(t, paso) { t.n += paso; pintarControles(t.el, t); if (elegida === t.f.k) pintarControles(barra, t); }
    function mover(t, a, hueco) {
        var d = { caja: t.f.caja, variante_id: t.f.vid, a: a, cantidad: t.n };
        if (hueco) d.hueco_id = hueco;
        enviar('mover', d, [t.el, barra]);
    }

    var repetir = 0, repetido = false;
    function soltar() { clearTimeout(repetir); clearInterval(repetir); repetir = 0; }
    raiz.addEventListener('pointerdown', function (e) {
        var b = e.target.closest('[data-h=menos], [data-h=mas]');
        if (!b || b.disabled || e.button > 0) return;
        var t = tarjetaDe(b), paso = b.dataset.h === 'mas' ? 1 : -1;
        soltar();
        repetido = false;
        repetir = setTimeout(function () {
            repetido = true;
            repetir = setInterval(function () { if (b.disabled) soltar(); else cambiar(t, paso); }, 90);
        }, 400);
    });
    ['pointerup', 'pointercancel', 'blur'].forEach(function (ev) { window.addEventListener(ev, soltar); });
    raiz.addEventListener('contextmenu', function (e) { if (e.target.closest('.cr-paso')) e.preventDefault(); });

    // En captura: con barra, tocar la fila entera la elige (ni foto ni enlace).
    raiz.addEventListener('click', function (e) {
        var fila = e.target.closest('.cr-f');
        if (!fila || !conBarra()) return;
        e.preventDefault();
        e.stopPropagation();
        elegida = elegida === fila.dataset.k || filas[fila.dataset.k].f.n < 1 ? null : fila.dataset.k;
        pintarBarra();
    }, true);

    raiz.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.crCaja) { ponerCaja(b.dataset.crCaja); return; }
        if (b.hasAttribute('data-cr-sin')) { soloSin = !soloSin; b.setAttribute('aria-pressed', soloSin); filtrar(); return; }
        if (b.hasAttribute('data-cr-vista')) { ponerVista(raiz.dataset.vista === 'lista' ? 'fotos' : 'lista'); return; }
        var t = tarjetaDe(b);
        switch (b.dataset.h) {
            case 'menos':
            case 'mas':
                if (repetido) { repetido = false; break; }
                cambiar(t, b.dataset.h === 'mas' ? 1 : -1);
                break;
            case 'todas': t.n = t.f.n; cambiar(t, 0); break;
            case 'rota': enviar('rota', { caja: t.f.caja, variante_id: t.f.vid }, [t.el, barra]); break;
            case 'mover':
                if (b.dataset.a === 'hueco' && !t.f.hueco) {
                    if (!window.PzHuecos) return;
                    pideHueco = t;
                    selHueco.value = '';
                    selHueco.dataset.huecoPara = t.f.nombre;
                    window.PzHuecos.abrir(selHueco);
                } else {
                    mover(t, b.dataset.a);
                }
                break;
            case 'todo': enviar('todo', { caja: b.closest('.cr-caja').dataset.caja }, [b.closest('.cr-caja')]); break;
            case 'cerrar': elegida = null; pintarBarra(); break;
            case 'undo':
                if (undo) { var que = undo; undo = null; toast.hidden = true; enviar('deshacer', { que: JSON.stringify(que) }); }
                break;
            case 'deshacer-mov': enviar('deshacer', { que: JSON.stringify({ movs: [parseInt(b.dataset.id, 10)] }) }, [b.parentNode]); break;
        }
    });

    selHueco.addEventListener('change', function () {
        var id = selHueco.value, t = pideHueco;
        pideHueco = null;
        if (id && t) mover(t, 'hueco', id);
    });
    buscar.addEventListener('input', filtrar);
    ancha.addEventListener('change', pintarBarra);

    function ponerCaja(c) {
        raiz.dataset.caja = c;
        $$('[data-cr-caja]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.crCaja === c); });
        guardar('piezas_cajas_cual', c);
        elegida = null;
        pintarBarra();
    }
    function ponerVista(v) {
        raiz.dataset.vista = v;
        $('[data-cr-vista]').innerHTML = v === 'lista' ? '<i class="bi bi-grid-3x3-gap"></i> Fotos' : '<i class="bi bi-list-ul"></i> Lista';
        guardar('piezas_cajas_reparto_vista', v);
        pintarBarra();
    }

    pintar();
    ponerCaja(leer('piezas_cajas_cual') === 'pedido' ? 'pedido' : 'impresas');
    ponerVista(leer('piezas_cajas_reparto_vista') === 'fotos' ? 'fotos' : 'lista');
})();
