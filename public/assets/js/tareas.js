(function () {
    'use strict';
    var raiz = document.getElementById('ta'), URLB = raiz.dataset.url;
    var hoja = document.getElementById('taHoja'), cuerpo = hoja.firstElementChild, opc = document.getElementById('taOpc');
    var caja = document.getElementById('taLista'), alta = document.getElementById('taAlta'), toast = document.getElementById('taToast');
    var bueno = document.getElementById('taEstado').textContent; // último estado que ha dado el servidor
    var E = JSON.parse(bueno);
    var lista = 'hoy', abierta = null, moviendo = null, porAbrir = false;
    var cola = Promise.resolve(), enCola = 0, pulsando = false, arrastrando = false, repintar = false;
    var pref = {
        ver: function (k) { try { return localStorage.getItem('ta_' + k) === '1'; } catch (e) { return false; } },
        poner: function (k, v) { try { localStorage.setItem('ta_' + k, v ? '1' : '0'); } catch (e) {} }
    };

    // ------------------------------------------------------------ utilidades
    function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function dos(n) { return (n < 10 ? '0' : '') + n; }
    function dia(f) { return f.getFullYear() + '-' + dos(f.getMonth() + 1) + '-' + dos(f.getDate()); }
    function tarea(id) { return E.tareas.find(function (t) { return t.id === id; }); }
    function mas(n) { var f = new Date(); f.setDate(f.getDate() + n); return f; }
    function cuando(s) {
        var h = s.slice(11, 16), d = s.slice(0, 10);
        if (d === dia(new Date())) return 'hoy ' + h;
        if (d === dia(mas(1))) return 'mañana ' + h;
        return new Date(d + 'T12:00').toLocaleDateString('es', { weekday: 'short', day: 'numeric', month: 'short' }) + ' ' + h;
    }
    var relojToast;
    function avisar(texto, deshacer) {
        clearTimeout(relojToast);
        toast.textContent = texto;
        if (deshacer) {
            var b = document.createElement('button');
            b.type = 'button'; b.textContent = 'Deshacer';
            b.onclick = function () { toast.hidden = true; deshacer(); };
            toast.appendChild(b);
        }
        (hoja.open ? hoja : opc.open ? opc : document.body).appendChild(toast); // un <dialog> tapa lo de fuera
        toast.hidden = false;
        relojToast = setTimeout(function () { toast.hidden = true; }, deshacer ? 6000 : Math.max(3500, texto.length * 90)); // los errores largos, tiempo para leerlos
    }

    // ------------------------------------------------------------ servidor
    function formulario(datos) {
        var f = new FormData();
        Object.keys(datos || {}).forEach(function (k) {
            var v = datos[k];
            if (Array.isArray(v)) v.forEach(function (x) { f.append(k + '[]', x); });
            else if (v && typeof v === 'object') Object.keys(v).forEach(function (x) { f.append(k + '[' + x + ']', v[x]); });
            else f.append(k, v === true ? '1' : v === false ? '0' : v);
        });
        return f;
    }
    function pedir(ruta, datos) {
        var op = { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        // keepalive: lo último que se escribe se guarda aunque se cierre la app
        if (datos !== undefined) { op.method = 'POST'; op.body = formulario(datos); op.keepalive = true; }
        return fetch(URLB + '/' + ruta, op).then(function (r) {
            if (r.redirected || (r.headers.get('content-type') || '').indexOf('json') === -1) {
                throw new Error(r.redirected ? 'Se ha cerrado la sesión. Recarga la página para entrar.' : 'El servidor ha fallado. No se ha guardado.');
            }
            return r.json().then(function (j) {
                if (!j.ok) { var e = new Error(j.mensaje || 'No se ha podido guardar.'); e.estado = j.tareas ? j : null; throw e; }
                return j;
            });
        }, function () { throw new Error('Sin conexión. No se ha guardado.'); });
    }
    /** Aplica el cambio en pantalla ya y lo manda en orden; si falla, vuelve a lo último guardado. */
    function hacer(ruta, datos, cambio) {
        if (cambio) { cambio(); pintar(); }
        enCola++;
        var p = cola.then(function () { return pedir(ruta, datos || {}); });
        cola = p.then(function (j) { enCola--; recibir(j); }, function (e) {
            enCola--;
            if (e.estado) recibir(e.estado);
            else if (!enCola) { E = JSON.parse(bueno); pintar(); }
            avisar(e.message);
        });
        return p.catch(function () { return null; });
    }
    function recibir(j) {
        bueno = JSON.stringify({ hoy: j.hoy, niveles: j.niveles, tareas: j.tareas });
        if (!enCola) { E = JSON.parse(bueno); pintar(); }
    }
    function refrescar() {
        if (enCola) return;
        pedir('estado').then(function (j) { if (!enCola) recibir(j); }).catch(function () {});
    }

    // ------------------------------------------------------------ listas
    function enHoy(t) { return t.hoy && (!t.hecha || t.hecha.slice(0, 10) === E.hoy); } // lo hecho otros días vuelve a su nivel
    function de(l, hechas) {
        var campo = l === 'hoy' ? 'orden_hoy' : 'orden';
        return E.tareas.filter(function (t) { return !!t.hecha === hechas && (l === 'hoy' ? enHoy(t) : !enHoy(t) && t.nivel === l); })
            .sort(function (a, b) {
                return hechas ? (a.hecha < b.hecha ? 1 : -1) : (b.estrella - a.estrella) || (a[campo] - b[campo]) || (b.id - a.id);
            });
    }
    function nombre(l) { return l === 'hoy' ? 'Hoy' : E.niveles[l]; }
    function primero(campo) { return Math.min.apply(null, E.tareas.map(function (t) { return t[campo]; }).concat(1)) - 1; }

    function meta(t) {
        var m = [], hechos = t.pasos.filter(function (p) { return p.hecho; }).length;
        if (lista === 'hoy') {
            if (t.dias > 0) m.push('<span class="ta-dias" title="Días que lleva en Hoy">+' + t.dias + '</span>');
            m.push('<span>' + esc(nombre(t.nivel)) + '</span>');
        }
        if (t.pasos.length) m.push('<span title="Pasos hechos"><i class="bi bi-list-check"></i>' + hechos + '/' + t.pasos.length + '</span>');
        if (t.notas) m.push('<span title="Tiene notas"><i class="bi bi-text-left"></i></span>');
        if (t.avisar && !t.avisada) m.push('<span title="Aviso"><i class="bi bi-bell"></i>' + esc(cuando(t.avisar)) + '</span>');
        return m.join('');
    }
    function fila(t) {
        if (t.hecha) {
            return '<li class="ta-fila ta-hecha" data-id="' + t.id + '"><button type="button" class="ta-check on" data-a="hecha" aria-label="Marcar como pendiente"></button>'
                + '<button type="button" class="ta-tit" data-a="abrir">' + esc(t.titulo) + '</button></li>';
        }
        var mov = moviendo === t.id, h = '<li class="ta-fila' + (t.estrella ? ' estrella' : '') + '" data-id="' + t.id + '" data-e="' + (+t.estrella) + '">'
            + '<button type="button" class="ta-check" data-a="hecha" aria-label="Marcar como hecha"></button>'
            + '<button type="button" class="ta-tit" data-a="abrir">' + esc(t.titulo) + '</button>'
            + '<span class="ta-asa" title="Arrastrar"><i class="bi bi-grip-vertical"></i></span>'
            + '<div class="ta-pie"><div class="ta-meta">' + meta(t) + '</div>'
            + '<button type="button" class="est' + (t.estrella ? ' on' : '') + '" data-a="estrella" aria-pressed="' + t.estrella + '" aria-label="Estrella" title="Arriba del todo"><i class="bi bi-star' + (t.estrella ? '-fill' : '') + '"></i></button>'
            + '<button type="button" class="sol' + (t.hoy ? ' on' : '') + '" data-a="hoy" aria-pressed="' + !!t.hoy + '" aria-label="Para hoy" title="' + (t.hoy ? 'Quitar de Hoy' : 'Para hoy') + '"><i class="bi bi-sun' + (t.hoy ? '-fill' : '') + '"></i></button>'
            + '<button type="button" class="mov" data-a="mover" aria-expanded="' + mov + '" aria-label="Mover" title="Mover"><i class="bi bi-arrow-left-right"></i></button></div>';
        if (mov) {
            h += '<div class="ta-mover">' + [1, 2, 3, 4].filter(function (n) { return lista === 'hoy' || n !== t.nivel; }).map(function (n) {
                return '<button type="button" class="ta-chip" data-a="nivel" data-n="' + n + '">' + esc(nombre(n)) + '</button>';
            }).join('') + '<span class="ta-orden"><button type="button" data-a="sube" aria-label="Subir"><i class="bi bi-arrow-up"></i></button><button type="button" data-a="baja" aria-label="Bajar"><i class="bi bi-arrow-down"></i></button></span></div>';
        }
        return h + '</li>';
    }

    var sortable = null, sortablePasos = null;
    function pintar() {
        if (pulsando || arrastrando) { repintar = true; return; } // no quitar un botón de debajo del dedo
        repintar = false;
        document.getElementById('taTitulo').textContent = nombre(lista);
        document.getElementById('taTabs').innerHTML = ['hoy', 1, 2, 3, 4].map(function (l) {
            return '<button type="button" data-l="' + l + '"' + (l === lista ? ' class="on" aria-current="true"' : '') + '><b>' + de(l, false).length + '</b><span>' + esc(nombre(l)) + '</span></button>';
        }).join('');
        alta.titulo.placeholder = lista === 'hoy' ? 'Añadir para hoy…' : 'Añadir a ' + nombre(lista) + '…';

        var vivas = de(lista, false), hechas = de(lista, true), ocultas = pref.ver('sin_hechas');
        var h = vivas.length ? '<ul class="ta-ul" id="taVivas">' + vivas.map(fila).join('') + '</ul>'
            : '<p class="ta-vacio">' + (lista === 'hoy' ? 'Nada para hoy. Añade algo abajo o pulsa el sol en una tarea.' : 'No hay nada pendiente aquí.') + '</p>';
        if (hechas.length) {
            h += '<button type="button" class="ta-verh" data-a="hechas" aria-expanded="' + !ocultas + '"><i class="bi bi-chevron-' + (ocultas ? 'right' : 'down') + '"></i>' + (ocultas ? 'Mostrar' : 'Ocultar') + ' hechas (' + hechas.length + ')</button>';
            if (!ocultas) h += '<ul class="ta-ul">' + hechas.map(fila).join('') + '</ul>';
        }
        if (sortable) { sortable.destroy(); sortable = null; }
        caja.innerHTML = h;
        var ul = document.getElementById('taVivas');
        if (ul && window.Sortable) {
            sortable = Sortable.create(ul, {
                handle: '.ta-asa', animation: 140, forceFallback: true, scroll: true,
                onMove: function (e) { return e.dragged.dataset.e === e.related.dataset.e; }, // las de estrella no se mezclan con el resto
                onStart: function () { arrastrando = true; },
                onEnd: function () {
                    arrastrando = false;
                    ordenar([].map.call(ul.children, function (li) { return +li.dataset.id; }));
                }
            });
        }
        if (hoja.open) pintarHoja();
    }
    function ordenar(ids) {
        var campo = lista === 'hoy' ? 'orden_hoy' : 'orden';
        hacer('orden', { lista: lista, ids: ids }, function () { ids.forEach(function (id, i) { tarea(id)[campo] = i + 1; }); });
    }

    // ------------------------------------------------------------ acciones sobre una tarea
    function cambiar(t, datos) {
        return hacer(t.id + '/cambiar', datos, function () {
            t = tarea(t.id);
            if (!t) return;
            if ('nivel' in datos && datos.nivel !== t.nivel) { t.nivel = datos.nivel; t.orden = primero('orden'); }
            if ('hoy' in datos) {
                if (datos.hoy && !t.hoy) t.orden_hoy = primero('orden_hoy');
                if (!datos.hoy && t.hoy) t.orden = primero('orden');
                t.hoy = datos.hoy === true ? E.hoy : datos.hoy || null; t.dias = 0;
            }
            if ('estrella' in datos) t.estrella = datos.estrella;
            if ('hecha' in datos) t.hecha = datos.hecha ? E.hoy + ' 23:59:59' : null;
            if ('avisar' in datos) { t.avisar = datos.avisar ? datos.avisar.replace('T', ' ') : null; t.avisada = false; }
            if ('titulo' in datos && datos.titulo.trim()) t.titulo = datos.titulo;
            if ('notas' in datos) t.notas = datos.notas;
        });
    }
    function alternarHecha(t) {
        var hecha = !t.hecha;
        cambiar(t, { hecha: hecha });
        if (hecha) avisar('Hecha', function () { cambiar(t, { hecha: false }); });
    }
    function borrar(t) {
        hacer(t.id + '/borrar', {}, function () { E.tareas = E.tareas.filter(function (x) { return x.id !== t.id; }); });
        avisar('Tarea borrada', function () { hacer(t.id + '/restaurar'); });
    }

    caja.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-a]');
        if (!b) return;
        var a = b.dataset.a;
        if (a === 'hechas') { pref.poner('sin_hechas', !pref.ver('sin_hechas')); return pintar(); }
        var t = tarea(+b.closest('[data-id]').dataset.id);
        if (!t) return;
        if (a === 'abrir') return abrir(t.id);
        if (a === 'mover') { moviendo = moviendo === t.id ? null : t.id; return pintar(); }
        if (a === 'hecha') return alternarHecha(t);
        if (a === 'estrella') return void cambiar(t, { estrella: !t.estrella });
        if (a === 'hoy') {
            var pone = !t.hoy, desde = t.hoy; // al deshacer conserva los días que llevaba
            cambiar(t, { hoy: pone });
            return avisar(pone ? 'Para hoy' : 'Vuelve a ' + nombre(t.nivel), function () { cambiar(t, { hoy: desde || false }); });
        }
        if (a === 'nivel') {
            var antes = { nivel: t.nivel, hoy: t.hoy || false }, n = +b.dataset.n;
            moviendo = null;
            cambiar(t, { nivel: n, hoy: false });
            return avisar('En ' + nombre(n), function () { cambiar(t, antes); });
        }
        if (a === 'sube' || a === 'baja') {
            var v = de(lista, false), i = v.indexOf(t), j = i + (a === 'sube' ? -1 : 1);
            if (!v[j] || v[j].estrella !== t.estrella) return;
            v[i] = v[j]; v[j] = t;
            ordenar(v.map(function (x) { return x.id; }));
        }
    });
    document.getElementById('taTabs').addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-l]');
        if (!b) return;
        lista = b.dataset.l === 'hoy' ? 'hoy' : +b.dataset.l;
        moviendo = null;
        pintar();
    });
    alta.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var texto = alta.titulo.value.trim();
        if (!texto) return;
        alta.titulo.value = '';
        hacer('crear', { titulo: texto, lista: lista }).then(function (j) { if (!j && !alta.titulo.value) alta.titulo.value = texto; });
    });

    // ------------------------------------------------------------ hoja de una tarea
    var relojTexto, sucio = {};
    function abrir(id, sinHistorial) {
        var t = tarea(id);
        if (!t) return avisar('Esa tarea ya no existe.');
        abierta = id; sucio = {}; porAbrir = !!sinHistorial;
        cuerpo.innerHTML = '<div class="ta-hcab"><button type="button" class="ta-check" data-h="hecha"></button>'
            + '<button type="button" class="ta-ib" data-h="cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></div>'
            + '<textarea class="ta-htit" name="titulo" rows="1" maxlength="255" enterkeyhint="done" aria-label="Título">' + esc(t.titulo) + '</textarea>'
            + '<div class="ta-sec"><div class="ta-chips" data-z="marcas"></div><div class="ta-nivel" data-z="nivel" role="group" aria-label="Nivel"></div></div>'
            + '<section class="ta-sec"><h3>Pasos <small data-z="cuenta"></small></h3><ul class="ta-pasos"></ul>'
            + '<form class="ta-mas" autocomplete="off"><input class="fv-input" name="paso" placeholder="Añadir un paso" aria-label="Añadir un paso" enterkeyhint="send"><button class="fv-btn" aria-label="Añadir paso"><i class="bi bi-plus-lg"></i></button></form>'
            + '<div class="ta-chips" data-z="verpasos"></div></section>'
            + '<section class="ta-sec"><h3>Notas</h3><textarea class="ta-notas" name="notas" rows="3" placeholder="Lo que haga falta recordar" aria-label="Notas">\n' + esc(t.notas) + '</textarea></section>'
            + '<section class="ta-sec"><h3>Recordármelo</h3><div class="ta-chips" data-z="rapidos"><button type="button" class="ta-chip" data-h="en1h">En 1 hora</button><button type="button" class="ta-chip" data-h="manana">Mañana</button><button type="button" class="ta-chip" data-h="lunes">El lunes</button><button type="button" class="ta-chip" data-h="sinaviso">Quitar aviso</button></div>'
            + '<div class="ta-fecha"><input class="fv-input" type="date" name="fecha" aria-label="Día del aviso"><input class="fv-input" type="time" name="hora" aria-label="Hora del aviso"></div><p class="ta-ayuda" data-z="aviso"></p></section>'
            + '<div class="ta-hpie"><span>Creada el ' + new Date(t.creada.replace(' ', 'T')).toLocaleDateString('es', { day: 'numeric', month: 'long', year: 'numeric' }) + '</span><button type="button" data-h="borrar"><i class="bi bi-trash"></i> Borrar</button></div>';
        ponerFecha(t);
        if (!hoja.open) hoja.showModal();
        document.activeElement && document.activeElement.blur(); // que no salte el teclado al abrir
        hoja.scrollTop = 0;
        if (!sinHistorial) history.pushState({ tarea: id }, '', URLB + '/' + id);
        if (sortablePasos) sortablePasos.destroy();
        var ul = cuerpo.querySelector('.ta-pasos');
        sortablePasos = window.Sortable ? Sortable.create(ul, {
            handle: '.ta-asa', animation: 140, forceFallback: true,
            onStart: function () { arrastrando = true; },
            onEnd: function () {
                arrastrando = false;
                // los ocultos conservan su sitio relativo: van detrás de los que se ven
                var t = tarea(abierta), ids = [].map.call(ul.children, function (li) { return +li.dataset.p; });
                t.pasos.forEach(function (p) { if (ids.indexOf(p.id) === -1) ids.push(p.id); });
                hacer(t.id + '/pasos/orden', { ids: ids }, function () {
                    var x = tarea(t.id);
                    x.pasos.sort(function (a, b) { return ids.indexOf(a.id) - ids.indexOf(b.id); });
                });
            }
        }) : null;
        pintarHoja();
    }
    function zona(z) { return cuerpo.querySelector('[data-z="' + z + '"]'); }
    function ponerFecha(t) {
        cuerpo.querySelector('[name=fecha]').value = t.avisar ? t.avisar.slice(0, 10) : '';
        cuerpo.querySelector('[name=hora]').value = t.avisar ? t.avisar.slice(11, 16) : '';
    }
    function pintarHoja() {
        var t = tarea(abierta);
        if (!t) return cerrar();
        var c = cuerpo.querySelector('[data-h=hecha]');
        c.classList.toggle('on', !!t.hecha);
        c.setAttribute('aria-label', t.hecha ? 'Marcar como pendiente' : 'Marcar como hecha');
        zona('marcas').innerHTML = '<button type="button" class="ta-chip' + (t.hoy ? ' on' : '') + '" data-h="hoy" aria-pressed="' + !!t.hoy + '"><i class="bi bi-sun' + (t.hoy ? '-fill' : '') + '"></i>Para hoy' + (t.dias > 0 ? ' <span class="ta-dias">+' + t.dias + '</span>' : '') + '</button>'
            + '<button type="button" class="ta-chip est' + (t.estrella ? ' on' : '') + '" data-h="estrella" aria-pressed="' + t.estrella + '"><i class="bi bi-star' + (t.estrella ? '-fill' : '') + '"></i>Estrella</button>';
        zona('nivel').innerHTML = [1, 2, 3, 4].map(function (n) {
            return '<button type="button" class="ta-chip' + (n === t.nivel ? ' on' : '') + '" data-h="nivel" data-n="' + n + '" aria-pressed="' + (n === t.nivel) + '"><span>' + esc(nombre(n)) + '</span></button>';
        }).join('');
        zona('aviso').textContent = !t.avisar ? 'Te avisa el bot de Telegram y, si lo activas, este dispositivo. Sin hora, a las 9:00.'
            : t.avisada ? 'Ya te avisé: ' + cuando(t.avisar) + '.' : 'Te avisaré ' + cuando(t.avisar) + '.';
        cuerpo.querySelector('[data-h=sinaviso]').hidden = !t.avisar;

        var ul = cuerpo.querySelector('.ta-pasos'), hechos = t.pasos.filter(function (p) { return p.hecho; });
        zona('cuenta').textContent = t.pasos.length ? hechos.length + '/' + t.pasos.length : '';
        var alFinal = pref.ver('pasos_final'), sin = pref.ver('pasos_sin_hechos');
        zona('verpasos').innerHTML = !hechos.length ? '' : '<button type="button" class="ta-chip' + (alFinal ? ' on' : '') + '" data-h="alfinal" aria-pressed="' + alFinal + '">Hechos al final</button>'
            + '<button type="button" class="ta-chip' + (sin ? ' on' : '') + '" data-h="sinhechos" aria-pressed="' + sin + '">Ocultar hechos (' + hechos.length + ')</button>';
        if (ul.contains(document.activeElement) && document.activeElement.tagName === 'TEXTAREA') return; // se está escribiendo en un paso
        var pasos = t.pasos.slice();
        if (sin) pasos = pasos.filter(function (p) { return !p.hecho; });
        else if (alFinal) pasos = pasos.filter(function (p) { return !p.hecho; }).concat(hechos);
        ul.innerHTML = pasos.map(function (p) {
            return '<li data-p="' + p.id + '"' + (p.hecho ? ' class="hecho"' : '') + '><button type="button" class="ta-check' + (p.hecho ? ' on' : '') + '" data-h="paso" aria-label="' + (p.hecho ? 'Marcar como pendiente' : 'Marcar como hecho') + '"></button>'
                + '<textarea rows="1" maxlength="500" enterkeyhint="done" aria-label="Paso">' + esc(p.texto) + '</textarea>'
                + '<button type="button" class="quita" data-h="quitapaso" aria-label="Quitar paso"><i class="bi bi-x-lg"></i></button><span class="ta-asa" title="Arrastrar"><i class="bi bi-grip-vertical"></i></span></li>';
        }).join('');
    }
    function guardarTexto() {
        clearTimeout(relojTexto);
        var t = tarea(abierta), d = sucio;
        sucio = {};
        if (t && Object.keys(d).length) {
            hacer(t.id + '/cambiar', d, function () {
                if ((d.titulo || '').trim()) t.titulo = d.titulo;
                if ('notas' in d) t.notas = d.notas;
            }).then(function (j) { if (!j && abierta === t.id) sucio = Object.assign(d, sucio); }); // lo escrito sigue en pantalla: se reintenta al cerrar
        }
    }
    function ponerAviso(valor) {
        var t = tarea(abierta);
        if (valor && new Date(valor) < new Date()) return avisar('Esa hora ya ha pasado.');
        cambiar(t, { avisar: valor });
        ponerFecha(tarea(abierta));
        if (valor && !pref.ver('push_dicho')) estadoPush().then(function (s) { pref.poner('push_dicho', true); if (s === 'no') avisar('Te avisará el bot. Las notificaciones de este dispositivo se activan en los ajustes de Tareas.'); });
    }
    function cerrar() { if (hoja.open) hoja.close(); }
    hoja.addEventListener('close', function () {
        if (document.activeElement && hoja.contains(document.activeElement)) document.activeElement.blur();
        guardarTexto();
        abierta = null;
        document.body.appendChild(toast);
        if (porAbrir) history.replaceState(null, '', URLB); // se entró directamente a esta tarea
        else if (history.state && history.state.tarea) history.back();
        pintar();
    });
    window.addEventListener('popstate', function () {
        if (hoja.open) cerrar();
        else if (history.state && history.state.tarea) abrir(history.state.tarea, true);
    });
    [hoja, opc].forEach(function (d) { d.addEventListener('click', function (ev) { if (ev.target === d) d.close(); }); });

    cuerpo.addEventListener('click', function (ev) {
        var b = ev.target.closest('[data-h]'), t = tarea(abierta);
        if (!b || !t) return;
        var li = b.closest('[data-p]'), paso = li && t.pasos.find(function (p) { return p.id === +li.dataset.p; }), hora = t.avisar ? t.avisar.slice(11, 16) : '09:00';
        switch (b.dataset.h) {
            case 'cerrar': return cerrar();
            case 'hecha': alternarHecha(t); if (!t.hecha) return; return cerrar();
            case 'hoy': return void cambiar(t, { hoy: !t.hoy });
            case 'estrella': return void cambiar(t, { estrella: !t.estrella });
            case 'nivel': return void cambiar(t, { nivel: +b.dataset.n });
            case 'borrar': cerrar(); return borrar(t);
            case 'alfinal': pref.poner('pasos_final', !pref.ver('pasos_final')); return pintarHoja();
            case 'sinhechos': pref.poner('pasos_sin_hechos', !pref.ver('pasos_sin_hechos')); return pintarHoja();
            case 'paso': return void hacer('pasos/' + paso.id + '/cambiar', { hecho: !paso.hecho }, function () { paso.hecho = !paso.hecho; });
            case 'quitapaso':
                if (!confirm('¿Borrar el paso «' + paso.texto + '»?')) return;
                return void hacer('pasos/' + paso.id + '/borrar', {}, function () { t.pasos = t.pasos.filter(function (p) { return p !== paso; }); });
            case 'en1h': var f = new Date(Date.now() + 3600000); return ponerAviso(dia(f) + 'T' + dos(f.getHours()) + ':' + dos(f.getMinutes()));
            case 'manana': return ponerAviso(dia(mas(1)) + 'T' + hora);
            case 'lunes': return ponerAviso(dia(mas((8 - new Date().getDay()) % 7 || 7)) + 'T' + hora);
            case 'sinaviso': return ponerAviso('');
        }
    });
    cuerpo.addEventListener('input', function (ev) {
        var n = ev.target.name;
        if (n !== 'titulo' && n !== 'notas') return;
        sucio[n] = ev.target.value;
        clearTimeout(relojTexto);
        relojTexto = setTimeout(guardarTexto, 900);
    });
    cuerpo.addEventListener('change', function (ev) {
        var el = ev.target, li = el.closest('[data-p]'), t = tarea(abierta);
        if (!t) return;
        if (li && el.tagName === 'TEXTAREA') {
            var paso = t.pasos.find(function (p) { return p.id === +li.dataset.p; });
            if (!paso) return;
            if (!el.value.trim()) { el.value = paso.texto; return; }
            paso.texto = el.value.trim();
            hacer('pasos/' + paso.id + '/cambiar', { texto: paso.texto });
        } else if (el.name === 'fecha') {
            ponerAviso(el.value ? el.value + 'T' + (cuerpo.querySelector('[name=hora]').value || '09:00') : '');
        } else if (el.name === 'hora') {
            var d = cuerpo.querySelector('[name=fecha]').value;
            if (!d) { // solo la hora: hoy, o mañana si ya ha pasado
                d = dia(new Date());
                if (new Date(d + 'T' + el.value) < new Date()) d = dia(mas(1));
            }
            ponerAviso(d + 'T' + (el.value || '09:00'));
        }
    });
    cuerpo.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter' && ev.target.tagName === 'TEXTAREA' && ev.target.name !== 'notas') { ev.preventDefault(); ev.target.blur(); }
    });
    cuerpo.addEventListener('focusout', function (ev) { if (ev.target.closest('.ta-pasos')) setTimeout(function () { if (hoja.open) pintar(); }, 0); });
    cuerpo.addEventListener('submit', function (ev) {
        ev.preventDefault();
        var i = ev.target.paso, texto = i.value.trim();
        if (!texto) return;
        i.value = '';
        hacer(abierta + '/pasos', { texto: texto }).then(function (j) { if (!j && !i.value) i.value = texto; });
    });

    // ------------------------------------------------------------ repintar sin molestar
    document.addEventListener('pointerdown', function () { pulsando = true; }, true);
    ['pointerup', 'pointercancel'].forEach(function (e) {
        document.addEventListener(e, function () { setTimeout(function () { pulsando = false; if (repintar) pintar(); }, 50); }, true); // el click llega justo después
    });
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') refrescar(); // también cambia el +1 si la app se quedó abierta de ayer
        else if (abierta) guardarTexto();
    });

    // ------------------------------------------------------------ notificaciones y ajustes
    var hayPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    /** El registro con la última versión de sw.js ya funcionando: una vieja recibe los avisos y no los pinta. */
    function registro() {
        return navigator.serviceWorker.register(document.documentElement.dataset.sw).then(function (r) {
            var nuevo = r.installing || r.waiting;
            if (!nuevo) return;
            return new Promise(function (listo) {
                nuevo.addEventListener('statechange', function () { if (nuevo.state === 'activated' || nuevo.state === 'redundant') listo(); });
                if (nuevo.state === 'activated') listo();
                setTimeout(listo, 5000);
            });
        }).then(function () { return navigator.serviceWorker.ready; });
    }
    function suscripcion() { return registro().then(function (r) { return r.pushManager.getSubscription(); }); }
    function estadoPush() {
        if (!hayPush) return Promise.resolve('sin');
        if (Notification.permission === 'denied') return Promise.resolve('bloqueado');
        if (Notification.permission !== 'granted') return Promise.resolve('no');
        return suscripcion().then(function (s) { return s ? 'si' : 'no'; }, function () { return 'no'; });
    }
    function b64(buf) { return btoa(String.fromCharCode.apply(null, new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); }
    /** Deja este dispositivo suscrito con la clave actual del servidor. */
    function suscribir() {
        return Promise.all([registro(), pedir('push/clave')]).then(function (x) {
            var pm = x[0].pushManager, clave = x[1].clave;
            return pm.getSubscription().then(function (s) {
                if (s && b64(s.options.applicationServerKey) === clave) return s;
                return (s ? s.unsubscribe() : Promise.resolve()).then(function () { return pm.subscribe({ userVisibleOnly: true, applicationServerKey: clave }); });
            });
        }).then(function (s) { return pedir('push/alta', { endpoint: s.endpoint, p256dh: b64(s.getKey('p256dh')), auth: b64(s.getKey('auth')) }); });
    }
    /** Tira la suscripción de este dispositivo y hace una nueva: la vieja puede haber caducado. */
    function renovar() {
        return suscripcion().then(function (s) {
            return s && pedir('push/baja', { endpoint: s.endpoint }).then(function () { return s.unsubscribe(); });
        }).then(suscribir);
    }
    function probarPush() {
        return suscripcion().then(function (s) { return pedir('push/probar', { endpoint: s ? s.endpoint : '' }); });
    }
    /** Lo que cuenta sw.js cuando le llega el de prueba; null si en 25 segundos no llega. */
    function llegada() {
        return new Promise(function (listo) {
            function oir(e) { if (e.data && e.data.aviso === 'prueba') fin(e.data); }
            function fin(r) { navigator.serviceWorker.removeEventListener('message', oir); listo(r); }
            navigator.serviceWorker.addEventListener('message', oir);
            navigator.serviceWorker.startMessages();
            setTimeout(function () { fin(null); }, 25000);
        });
    }
    function pintarPush() {
        var txt = document.getElementById('taPushTxt'), btn = document.getElementById('taPushBtns');
        return estadoPush().then(function (s) {
            txt.textContent = {
                sin: 'Este navegador no admite notificaciones. Los avisos te llegarán por el bot.',
                bloqueado: 'Están bloqueadas. Mantén pulsado el icono de Trackbitos, entra en Información de la aplicación y permite las notificaciones.',
                no: 'Desactivadas. Los avisos te llegan solo por el bot.',
                si: 'Activadas. Los avisos te llegan aquí y por el bot.'
            }[s];
            btn.innerHTML = s === 'no' ? '<button type="button" class="fv-btn fv-btn-pri" style="height:44px" data-push="alta"><i class="bi bi-bell"></i>Activar notificaciones</button>'
                : s === 'si' ? '<button type="button" class="ta-chip" data-push="probar">Probar</button><button type="button" class="ta-chip" data-push="baja">Desactivar</button>' : '';
        });
    }
    opc.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-cerrar]')) return opc.close();
        var b = ev.target.closest('[data-push]');
        if (!b) return;
        b.disabled = true;
        var p;
        if (b.dataset.push === 'alta') {
            p = Notification.requestPermission().then(function (r) { if (r === 'granted') return suscribir().then(function () { avisar('Notificaciones activadas'); }); });
        } else if (b.dataset.push === 'probar') {
            var llega = llegada();
            p = suscribir().then(probarPush).catch(function () { return renovar().then(probarPush); }).then(function () {
                document.getElementById('taPushTxt').textContent = 'Enviada. Esperando a que llegue…';
                return llega;
            }).then(function (r) {
                avisar(!r ? 'Google la ha aceptado, pero no ha llegado a este móvil. Revisa la conexión y el ahorro de batería de Chrome.'
                    : r.error ? 'Ha llegado, pero no se ha podido enseñar: ' + r.error
                    : 'Ha llegado. Si no la ves, el móvil la está ocultando: mira las notificaciones de Chrome y de Trackbitos en Ajustes.');
            });
        } else {
            p = suscripcion().then(function (s) { return s && pedir('push/baja', { endpoint: s.endpoint }).then(function () { return s.unsubscribe(); }); });
        }
        p.catch(function (e) { avisar(e.name === 'AbortError' ? 'El navegador no ha podido activar las notificaciones.' : e.message); }).then(pintarPush);
    });
    document.getElementById('taAjustes').addEventListener('click', function () {
        opc.querySelector('.ta-nombres').innerHTML = [1, 2, 3, 4].map(function (n) {
            return '<input class="fv-input" name="n' + n + '" maxlength="30" value="' + esc(nombre(n)) + '" aria-label="Nombre del nivel ' + n + '">';
        }).join('');
        opc.showModal();
        document.activeElement && document.activeElement.blur();
        pintarPush();
    });
    document.getElementById('taNiveles').addEventListener('submit', function (ev) {
        ev.preventDefault();
        var f = ev.target;
        hacer('niveles', { nombres: { 1: f.n1.value, 2: f.n2.value, 3: f.n3.value, 4: f.n4.value } }).then(function (j) { if (j) { opc.close(); avisar('Nombres guardados'); } });
    });
    opc.addEventListener('close', function () { document.body.appendChild(toast); });
    // Si este dispositivo ya las tenía, se confirma en el servidor (la suscripción puede cambiar sola)
    estadoPush().then(function (s) { if (s === 'si') suscribir().catch(function () {}); });

    // ------------------------------------------------------------ inicio
    pintar();
    if (+raiz.dataset.abrir) {
        var pedida = tarea(+raiz.dataset.abrir);
        if (pedida) { lista = enHoy(pedida) ? 'hoy' : pedida.nivel; pintar(); abrir(pedida.id, true); }
        else { history.replaceState(null, '', URLB); avisar('Esa tarea ya no existe.'); }
    } else if (history.state && history.state.tarea) {
        history.replaceState(null, '', URLB);
    }
})();
