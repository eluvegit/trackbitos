/*
 * Últimas impresas: repartir lo recién sacado de las placas.
 *
 * El servidor devuelve el estado entero tras cada acción y aquí se repinta
 * cada tarjeta en su sitio: ninguna se quita ni cambia de orden mientras la
 * página está abierta, para que no se mueva nada bajo el dedo.
 */
(function () {
    'use strict';
    var cfg = window.UL, raiz = document.getElementById('ultimas');
    if (!cfg || !raiz) return;

    var $ = function (s, d) { return (d || raiz).querySelector(s); };
    var $$ = function (s, d) { return Array.prototype.slice.call((d || raiz).querySelectorAll(s)); };
    var cajaPlacas = $('[data-ul-placas]'), selHueco = document.getElementById('ulHueco'), toast = $('[data-ul-toast]');

    var estado = cfg.estado;
    var tarjetas = {};      // clave de fila => { el, fila, n }
    var secciones = {};     // id de placa => elemento
    var filtro = 'todas';
    var actual = null;      // clave de la pieza a la vista en «De una en una»
    var cola = Promise.resolve();
    var pideHueco = null;   // tarjeta que espera a que se elija hueco
    var undo = null, relojToast = 0;

    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function uds(n) { return n + (n === 1 ? ' pieza' : ' piezas'); }
    function poner(el, html) { if (el._html !== html) { el.innerHTML = html; el._html = html; } }

    /* ---------- hablar con el servidor ---------- */

    // De una en una y en orden: dos toques rápidos no se pisan.
    function enviar(ruta, datos, tarjeta) {
        if (tarjeta) tarjeta.el.classList.add('ocupada');
        var cuerpo = new FormData();
        cuerpo.append(cfg.csrf[0], cfg.csrf[1]);
        Object.keys(datos).forEach(function (k) { cuerpo.append(k, datos[k]); });

        cola = cola.then(function () {
            return fetch(cfg.url + '/' + ruta, { method: 'POST', body: cuerpo, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) {
                    return r.json().catch(function () { throw new Error('El servidor no ha respondido bien. Recarga la página para ver cómo ha quedado.'); });
                }, function () { throw new Error('Sin conexión. Recarga la página para comprobar si se ha guardado.'); })
                .then(function (r) {
                    if (r.estado) { estado = r.estado; pintar(); }
                    if (!r.ok) throw new Error(r.mensaje || 'No se ha podido guardar.');
                    if (window.PzHuecos && window.PzHuecos.refrescar) window.PzHuecos.refrescar();
                    avisar(r.mensaje, r.deshacer);
                    if (tarjeta) seguir(tarjeta);
                });
        }).catch(function (e) { avisar(e.message, null, true); })
            .then(function () { if (tarjeta) tarjeta.el.classList.remove('ocupada'); });
    }

    function avisar(texto, deshacer, error) {
        undo = deshacer && Object.keys(deshacer).length ? deshacer : null;
        $('[data-ul-toast-txt]').textContent = texto;
        $('[data-ul-toast-undo]').hidden = !undo;
        toast.classList.toggle('error', !!error);
        toast.hidden = false;
        clearTimeout(relojToast);
        relojToast = setTimeout(function () { toast.hidden = true; }, undo ? 10000 : (error ? 7000 : 2500));
    }

    /* ---------- pintar ---------- */

    function crearTarjeta(f) {
        var el = document.createElement('article');
        el.className = 'ul-c';
        el.dataset.k = f.k;
        el.innerHTML =
            (f.img ? '<a class="ul-foto" href="' + esc(f.imgG) + '" data-foto-grande title="Ver en grande"><img src="' + esc(f.img) + '" alt="' + esc(f.nombre) + '" loading="lazy"></a>'
                   : '<span class="ul-foto"><i class="bi bi-image"></i></span>')
            + '<div class="ul-info"><a class="ul-nom" href="' + esc(cfg.pieza + '/' + f.vid) + '">' + esc(f.nombre) + '</a>'
            + '<div class="ul-quedan"></div>'
            + '<button type="button" class="ul-malas" data-h="desmala" title="Quitar una de las malas"></button></div>'
            + '<div class="ul-cant ul-ctrl"><div class="ul-paso-n">'
            + '<button type="button" data-h="menos" aria-label="Una menos"><i class="bi bi-dash-lg"></i></button><output aria-live="polite"></output>'
            + '<button type="button" data-h="mas" aria-label="Una más"><i class="bi bi-plus-lg"></i></button></div><div class="ul-rap"></div></div>'
            + '<div class="ul-dest ul-ctrl"><button type="button" data-h="mover" data-a="hueco"></button>'
            + '<button type="button" data-h="mover" data-a="pedido"></button><button type="button" data-h="mover" data-a="impresas"></button></div>'
            + '<button type="button" class="ul-mal ul-ctrl" data-h="mal" title="Se rompió o salió mal: descuenta 1 y lo apunta en su placa"><i class="bi bi-heartbreak"></i> Salió mal (1)</button>'
            + '<div class="ul-en"></div>';
        return { el: el, fila: f, n: f.quedan };
    }

    function pintarTarjeta(t, f) {
        // Tras cada movimiento vuelve a proponer todas las que quedan.
        if (f.quedan !== t.fila.quedan) t.n = f.quedan;
        t.fila = f;
        var el = t.el, hecha = f.quedan < 1;
        el.classList.toggle('hecha', hecha);
        poner($('.ul-quedan', el), hecha ? '<i class="bi bi-check2-circle"></i> Repartida' : '<b>' + f.quedan + '</b> por repartir' + (f.copias !== f.quedan ? ' de ' + f.copias : ''));

        // «Por repartir» cuenta todas las placas: las etiquetas suman el total.
        var e = function (clase, txt, n) { return '<span class="' + clase + '">' + txt + (n === null ? '' : ' <b>' + n + '</b>') + '</span>'; };
        poner($('.ul-en', el), !f.en ? '' : e('tot', 'Total', f.en.total)
            + (f.hueco ? e('hue', esc(f.hueco), f.en.hueco) : e('sin', 'Sin hueco', f.en.hueco || null))
            + (f.en.impresas ? e('pen', 'Pendientes', f.en.impresas) : '')
            + (f.en.pedido ? e('ped', 'Pedido', f.en.pedido) : '')
            + (f.en.ultimas ? e('ult', 'Por repartir', f.en.ultimas) : ''));

        var malas = $('.ul-malas', el);
        malas.hidden = f.malas < 1 || !f.linea;
        poner(malas, f.malas + (f.malas === 1 ? ' mala' : ' malas') + ' <i class="bi bi-arrow-counterclockwise"></i> Deshacer 1');
        pintarCantidad(t);
    }

    function pintarCantidad(t) {
        var f = t.fila, el = t.el, max = Math.max(1, f.quedan);
        t.n = Math.min(max, Math.max(1, t.n));
        $('output', el).textContent = t.n;
        $('[data-h=menos]', el).disabled = t.n <= 1;
        $('[data-h=mas]', el).disabled = t.n >= max;

        var rapidas = [1, 2, 5, 10].filter(function (n) { return n < f.quedan; }).map(function (n) {
            return '<button type="button" data-h="n" data-n="' + n + '" aria-pressed="' + (t.n === n) + '">' + n + '</button>';
        });
        rapidas.push('<button type="button" data-h="n" data-n="' + max + '" aria-pressed="' + (t.n === max) + '">Todas</button>');
        poner($('.ul-rap', el), rapidas.join(''));

        var bh = $('[data-a=hueco]', el);
        bh.classList.toggle('sin', !f.hueco);
        poner(bh, '<i class="bi ' + (f.hueco ? 'bi-geo-alt-fill' : 'bi-geo-alt') + '"></i><span>' + t.n + ' → ' + (f.hueco ? esc(f.hueco) : 'hueco…') + '</span>');
        bh.title = f.hueco ? 'Guardar en su hueco' : 'No tiene hueco: elige uno';
        poner($('[data-a=pedido]', el), '<i class="bi bi-bag-fill"></i><span>' + t.n + ' → Pedido</span>');
        poner($('[data-a=impresas]', el), '<i class="bi bi-box-seam-fill"></i><span>' + t.n + ' → Pendientes</span>');
    }

    function seccion(id) {
        if (secciones[id]) return secciones[id];
        var p = estado.placas.filter(function (x) { return x.id === id; })[0];
        var s = document.createElement('section');
        s.className = 'ul-placa';
        s.dataset.placa = id;
        s.innerHTML = '<div class="ul-ph"><h2>' + (p ? '<a href="' + esc(p.url) + '" title="Abrir la bitácora">Placa ' + esc(p.corto) + '</a><small>' + esc(p.nombre) + '</small>'
                : 'Sin placa<small>Entraron en esta caja a mano</small>') + '</h2>'
            + '<div class="ul-resto"><span>Lo que queda:</span>'
            + '<button type="button" data-h="resto" data-a="impresas"><i class="bi bi-box-seam"></i> A pendientes</button>'
            + '<button type="button" data-h="resto" data-a="hueco" title="Solo las que ya tienen hueco"><i class="bi bi-geo-alt"></i> A sus huecos</button>'
            + '<button type="button" data-h="resto" data-a="pedido"><i class="bi bi-bag"></i> A pedido</button></div></div>'
            + '<div class="ul-lista"></div>';
        cajaPlacas.appendChild(s);
        return (secciones[id] = s);
    }

    function pintar() {
        var vistas = {}, porPlaca = {}, total = 0;

        // Primero las secciones, en el orden de las placas (la más nueva arriba).
        estado.placas.forEach(function (p) { seccion(p.id); });
        estado.filas.forEach(function (f) {
            vistas[f.k] = true;
            total += f.quedan;
            porPlaca[f.placa] = (porPlaca[f.placa] || 0) + f.quedan;
            var t = tarjetas[f.k];
            if (!t) {
                t = tarjetas[f.k] = crearTarjeta(f);
                $('.ul-lista', seccion(f.placa)).appendChild(t.el);
            }
            pintarTarjeta(t, f);
        });
        // La que ya no viene en el estado se da por repartida, sin quitarla.
        Object.keys(tarjetas).forEach(function (k) {
            if (vistas[k]) return;
            var f = tarjetas[k].fila, copia = {};
            Object.keys(f).forEach(function (c) { copia[c] = f[c]; });
            copia.quedan = 0;
            copia.en = null; // Sin datos nuevos: mejor nada que una cuenta vieja.
            pintarTarjeta(tarjetas[k], copia);
        });
        Object.keys(secciones).forEach(function (id) { secciones[id].classList.toggle('vacia', !porPlaca[id]); });

        poner($('[data-ul-resumen]'), total ? '<span><b>' + total + '</b> ' + (total === 1 ? 'pieza' : 'piezas') + ' por repartir</span>' : '<span>Todo repartido</span>');
        pintarFiltro(porPlaca, total);
        pintarRecoger();
        pintarHistorial();

        var vacia = $('.ul-vacia', cajaPlacas);
        if (!Object.keys(tarjetas).length && !vacia) {
            cajaPlacas.insertAdjacentHTML('beforeend', '<div class="ul-vacia"><i class="bi bi-check2-circle"></i>No hay nada por repartir.<br>Cuando des de alta una placa impresa, sus piezas aparecen aquí.</div>');
        } else if (Object.keys(tarjetas).length && vacia) {
            vacia.remove();
        }
        colocar();
    }

    function pintarFiltro(porPlaca, total) {
        var ids = Object.keys(secciones);
        var caja = $('[data-ul-filtro]');
        caja.hidden = ids.length < 2;
        var boton = function (v, txt, n) { return '<button type="button" data-h="filtro" data-v="' + v + '" aria-pressed="' + (filtro === v) + '">' + txt + '<b>' + n + '</b></button>'; };
        poner(caja, boton('todas', 'Todas', total) + $$('.ul-placa', cajaPlacas).map(function (s) {
            var id = s.dataset.placa;
            var p = estado.placas.filter(function (x) { return String(x.id) === id; })[0];
            return boton(id, p ? esc(p.corto) : (id === '0' ? 'Sin placa' : '#' + id), porPlaca[id] || 0);
        }).join(''));
    }

    function pintarRecoger() {
        var l = estado.sinRecoger;
        poner($('[data-ul-recoger]'), !l.length ? '' : '<div class="ul-recoger"><p>' + (l.length === 1 ? 'Hay una placa impresa' : 'Hay ' + l.length + ' placas impresas') + ' sin dar de alta. ¿La has sacado ya de la impresora?</p>'
            + l.map(function (p) {
                return '<div class="ul-recoger-f"><span><b>' + esc(p.corto) + '</b> ' + esc(p.nombre) + ' <small>· ' + uds(p.uds) + ' · ' + esc(p.fecha) + '</small></span>'
                    + '<button type="button" data-h="recoger" data-id="' + p.id + '"><i class="bi bi-box-arrow-in-down"></i> Repartir</button></div>';
            }).join('') + '</div>');
    }

    function pintarHistorial() {
        var caja = $('[data-ul-historial]'), det = $('details', caja), abierto = det && det.open;
        poner(caja, !estado.historial.length ? '' : '<details class="ul-hist fv-panel"><summary><i class="bi bi-clock-history"></i> Lo último que has repartido</summary><div>'
            + estado.historial.map(function (h) {
                return '<div class="ul-hist-f"><time>' + esc(h.hora) + '</time><span>' + esc(h.nombre) + ' · <b>' + h.n + '</b> → ' + esc(h.a) + '</span>'
                    + '<button type="button" data-h="deshacer-mov" data-id="' + h.id + '"><i class="bi bi-arrow-counterclockwise"></i> Deshacer</button></div>';
            }).join('') + '</div></details>');
        det = $('details', caja);
        if (det && abierto) det.open = true;
    }

    /* ---------- vistas y filtro ---------- */

    function visibles() {
        return $$('.ul-c', cajaPlacas).filter(function (el) { return filtro === 'todas' || el.closest('.ul-placa').dataset.placa === filtro; });
    }

    // Qué se ve: el filtro de placa y, de una en una, solo la actual.
    function colocar() {
        $$('.ul-placa', cajaPlacas).forEach(function (s) { s.hidden = filtro !== 'todas' && s.dataset.placa !== filtro; });
        var uno = raiz.dataset.vista === 'uno', lista = visibles();
        if (!lista.some(function (el) { return el.dataset.k === actual; })) {
            var primera = lista.filter(function (el) { return !el.classList.contains('hecha'); })[0] || lista[0];
            actual = primera ? primera.dataset.k : null;
        }
        $$('.ul-c', cajaPlacas).forEach(function (el) { el.classList.toggle('actual', el.dataset.k === actual); });
        $$('.ul-placa', cajaPlacas).forEach(function (s) { s.classList.toggle('con-actual', !!$('.actual', s)); });

        $('[data-ul-paso]').hidden = !uno || lista.length < 2;
        $('[data-ul-pos]').textContent = (lista.findIndex(function (el) { return el.dataset.k === actual; }) + 1) + ' de ' + lista.length;

        // En grande se ve la foto buena, no la miniatura.
        var t = tarjetas[actual], img = uno && t ? $('.ul-foto img', t.el) : null;
        if (img && t.fila.imgG && img.getAttribute('src') !== t.fila.imgG) img.src = t.fila.imgG;
    }

    function ir(paso) {
        var lista = visibles();
        if (!lista.length) return;
        var i = lista.findIndex(function (el) { return el.dataset.k === actual; });
        actual = lista[(i + paso + lista.length) % lista.length].dataset.k;
        colocar();
    }

    // De una en una: repartida del todo, pasa sola a la siguiente con algo.
    function seguir(t) {
        if (raiz.dataset.vista !== 'uno' || t.fila.quedan > 0 || t.fila.k !== actual) return;
        var lista = visibles(), i = lista.indexOf(t.el);
        var sig = lista.slice(i + 1).concat(lista.slice(0, i)).filter(function (el) { return !el.classList.contains('hecha'); })[0];
        if (!sig) return;
        setTimeout(function () {
            if (actual !== t.fila.k || t.fila.quedan > 0) return;
            actual = sig.dataset.k;
            colocar();
        }, 450);
    }

    function ponerVista(v, guardar) {
        raiz.dataset.vista = v;
        $$('[data-ul-vista]').forEach(function (b) { b.setAttribute('aria-pressed', b.dataset.ulVista === v); });
        if (guardar) { try { localStorage.setItem('piezas_ultimas_vista', v); } catch (e) { /* sin almacenamiento */ } }
        colocar();
    }

    /* ---------- toques ---------- */

    function mover(t, a, huecoId) {
        var d = { linea: t.fila.linea, variante_id: t.fila.vid, a: a, cantidad: t.n };
        if (huecoId) d.hueco_id = huecoId;
        enviar('mover', d, t);
    }

    function cambiar(t, paso) { t.n += paso; pintarCantidad(t); }

    // Mantener pulsado − o + sigue contando.
    var repetir = 0, repetido = false;
    function soltar() { clearTimeout(repetir); clearInterval(repetir); repetir = 0; }
    raiz.addEventListener('pointerdown', function (e) {
        var b = e.target.closest('[data-h=menos], [data-h=mas]');
        if (!b || b.disabled || e.button > 0) return;
        var t = tarjetas[b.closest('.ul-c').dataset.k], paso = b.dataset.h === 'mas' ? 1 : -1;
        soltar();
        repetido = false;
        repetir = setTimeout(function () {
            repetido = true;
            repetir = setInterval(function () { if (b.disabled) soltar(); else cambiar(t, paso); }, 90);
        }, 400);
    });
    ['pointerup', 'pointercancel', 'blur'].forEach(function (ev) { window.addEventListener(ev, soltar); });
    raiz.addEventListener('contextmenu', function (e) { if (e.target.closest('.ul-paso-n')) e.preventDefault(); });

    raiz.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.ulVista) { ponerVista(b.dataset.ulVista, true); return; }
        if (b.dataset.ulIr) { ir(parseInt(b.dataset.ulIr, 10)); return; }
        if (b.hasAttribute('data-ul-toast-undo')) {
            if (undo) { var que = undo; undo = null; toast.hidden = true; enviar('deshacer', { que: JSON.stringify(que) }); }
            return;
        }

        var tarj = b.closest('.ul-c'), t = tarj ? tarjetas[tarj.dataset.k] : null;
        switch (b.dataset.h) {
            case 'menos':
            case 'mas':
                // El toque que cierra una pulsación larga ya ha contado.
                if (repetido) { repetido = false; break; }
                cambiar(t, b.dataset.h === 'mas' ? 1 : -1);
                break;
            case 'n': t.n = parseInt(b.dataset.n, 10); pintarCantidad(t); break;
            case 'mal': enviar('mal', { linea: t.fila.linea, variante_id: t.fila.vid }, t); break;
            case 'desmala': enviar('deshacer', { que: JSON.stringify({ mala: t.fila.linea }) }, t); break;
            case 'mover':
                if (b.dataset.a === 'hueco' && !t.fila.hueco) {
                    if (!window.PzHuecos) return;
                    pideHueco = t;
                    selHueco.value = '';
                    selHueco.dataset.huecoPara = t.fila.nombre;
                    window.PzHuecos.abrir(selHueco);
                } else {
                    mover(t, b.dataset.a);
                }
                break;
            case 'resto':
                b.disabled = true;
                enviar('resto', { placa: b.closest('.ul-placa').dataset.placa, a: b.dataset.a });
                cola.then(function () { b.disabled = false; });
                break;
            case 'recoger': b.disabled = true; enviar('recoger/' + b.dataset.id, {}); cola.then(function () { b.disabled = false; }); break;
            case 'deshacer-mov': b.disabled = true; enviar('deshacer', { que: JSON.stringify({ movs: [parseInt(b.dataset.id, 10)] }) }); cola.then(function () { b.disabled = false; }); break;
            case 'filtro': filtro = b.dataset.v; actual = null; pintar(); break;
        }
    });

    selHueco.addEventListener('change', function () {
        var id = selHueco.value, t = pideHueco;
        pideHueco = null;
        if (id && t) mover(t, 'hueco', id);
    });

    document.addEventListener('keydown', function (e) {
        if (raiz.dataset.vista !== 'uno' || e.target.closest('input, textarea, select, .hp-capa') || document.querySelector('.modal.show')) return;
        if (e.key === 'ArrowLeft') ir(-1);
        else if (e.key === 'ArrowRight') ir(1);
    });

    /* ---------- arranque ---------- */

    // ?placa=48 (desde la bitácora) entra ya con esa placa elegida.
    var pedida = new URLSearchParams(location.search).get('placa');
    if (pedida && estado.placas.some(function (p) { return String(p.id) === pedida; })) filtro = pedida;
    pintar();

    var vista = null;
    try { vista = localStorage.getItem('piezas_ultimas_vista'); } catch (e) { /* sin almacenamiento */ }
    if (['uno', 'fotos', 'lista'].indexOf(vista) < 0) vista = innerWidth < 700 ? 'uno' : (innerWidth < 1200 ? 'fotos' : 'lista');
    ponerVista(vista, false);
})();
