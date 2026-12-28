(function () {
    // ---- Modo claro / oscuro (claro por defecto, se recuerda en este navegador) ----
    var tema = document.querySelector('[data-tema]');
    if (tema) {
        tema.addEventListener('click', function () {
            var oscuro = document.documentElement.dataset.theme !== 'dark';
            if (oscuro) {
                document.documentElement.dataset.theme = 'dark';
            } else {
                delete document.documentElement.dataset.theme;
            }
            try { localStorage.setItem('inv-tema', oscuro ? 'dark' : 'light'); } catch (e) {}
        });
    }

    // ---- Visor de foto a pantalla completa ----
    var visor = document.getElementById('inv-visor');
    if (visor) {
        var img    = visor.querySelector('[data-visor-img]');
        var nombre = visor.querySelector('[data-visor-nombre]');
        var codigo = visor.querySelector('[data-visor-codigo]');
        var stock  = visor.querySelector('[data-visor-stock]');

        var turno = 0;

        var cerrar = function () {
            visor.hidden = true;
            turno++;
            img.src = '';
            img.removeAttribute('style');
        };

        // Se abre ya al tamaño final con la miniatura (que está cargada) y se
        // cambia por la grande cuando termina de bajar: sin saltos de tamaño.
        // La grande mide hasta 1600 px de lado; la miniatura, 400.
        var abrir = function (boton) {
            var grande = boton.dataset.grande;
            var mini   = boton.querySelector('img');
            var mio    = ++turno;

            img.removeAttribute('style');
            if (!mini || !mini.naturalWidth) {
                img.src = grande;
                return;
            }

            var ancho = mini.naturalWidth;
            var alto  = mini.naturalHeight;
            var lado  = Math.max(ancho, alto);
            var tope  = lado >= 400 ? 1600 / lado : 1;
            var cajaW = Math.min(900, window.innerWidth - 48) - 36;
            var cajaH = window.innerHeight - 220;
            var escala = Math.min(cajaW / ancho, cajaH / alto, tope);

            img.style.width  = Math.round(ancho * escala) + 'px';
            img.style.height = Math.round(alto * escala) + 'px';
            img.src = mini.currentSrc || mini.src;

            var carga = new Image();
            carga.onload = function () {
                if (mio === turno) img.src = grande;
            };
            carga.src = grande;
        };

        document.addEventListener('click', function (e) {
            var boton = e.target.closest('[data-foto]');
            if (boton && !boton.disabled && boton.dataset.grande) {
                abrir(boton);
                nombre.textContent = boton.dataset.nombre;
                codigo.textContent = boton.dataset.codigo;
                codigo.classList.toggle('sin', boton.dataset.sinHueco === '1');
                // Con hueco, el código lleva al estuche (salvo dentro del propio estuche)
                boton.dataset.huecoUrl ? codigo.setAttribute('href', boton.dataset.huecoUrl) : codigo.removeAttribute('href');
                stock.textContent = boton.dataset.stock + ' uds.';
                visor.hidden = false;
                return;
            }
            if (!visor.hidden && (e.target === visor || e.target.closest('[data-visor-cerrar]'))) {
                cerrar();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !visor.hidden) cerrar();
        });
    }

    // ---- Buscador: filtra por nombre (o código de hueco) y categoría mientras se escribe ----
    var buscador = document.querySelector('[data-buscador]');
    if (!buscador) return;

    var input       = buscador.querySelector('[data-buscar]');
    var limpiar     = buscador.querySelector('[data-limpiar]');
    var chips       = document.querySelector('[data-chips]');
    var contador    = document.querySelector('[data-contador]');
    var vacio       = document.querySelector('[data-vacio]');
    var piezas      = Array.prototype.slice.call(document.querySelectorAll('[data-pieza]'));
    var botonStock  = document.querySelector('[data-solo-stock]');
    var soloStock   = !!(botonStock && botonStock.classList.contains('activo'));

    var normalizar = function (texto) {
        return texto.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();
    };

    piezas.forEach(function (p) {
        p._nombre = normalizar(p.dataset.nombre);
        p._codigo = normalizar(p.dataset.codigo || '');
        p._sku = normalizar(p.dataset.sku || '');
        p._partes = normalizar(p.dataset.partes || '');
    });

    // "E1H2" (o "e1 h2") es ese hueco; "E1" todo el estuche. Tras lo escrito
    // no puede seguir otra cifra: "E1" no es "E10H2" ni "E1H1" es "E1H10".
    // A medio escribir ("E1H") sí vale cualquier cifra detrás.
    var esCifra = function (c) { return c !== '' && c >= '0' && c <= '9'; };
    var esDeHueco = function (codigo, q) {
        return codigo !== '' && codigo.indexOf(q) === 0
            && !(esCifra(q.charAt(q.length - 1)) && esCifra(codigo.charAt(q.length)));
    };

    var catActiva = (chips && chips.querySelector('.activo')) ? chips.querySelector('.activo').dataset.cat : '0';

    // Dos modos, siempre a la vista en el selector: 'nombre' filtra al escribir;
    // 'ia' no hace nada hasta que se pregunta.
    var modo = 'nombre';
    var ia   = null; // ids que ha elegido la IA, en su orden; null = sin respuesta

    var icono          = buscador.querySelector('[data-buscador-icono]');
    var botonPreguntar = buscador.querySelector('[data-preguntar]');
    var botonesModo    = document.querySelectorAll('[data-modo]');
    var ejemplos       = document.querySelector('[data-ejemplos]');
    var respuesta      = document.querySelector('[data-respuesta]');
    var respuestaTexto = document.querySelector('[data-respuesta-texto]');
    var vacioTexto     = document.querySelector('[data-vacio-texto]');
    var preguntarVacio = document.querySelector('[data-preguntar-vacio]');
    var recientes      = document.querySelector('[data-recientes]');
    var turnoIa        = 0;

    // Registro de lo que se busca por nombre: se anota al parar de escribir, o
    // antes si se pulsa Intro o se sale de la página. Las de la IA las anota el servidor.
    var porAnotar   = false;
    var relojAnotar = null;
    var anotar = function () {
        clearTimeout(relojAnotar);
        var q = input.value.trim();
        if (!porAnotar || modo !== 'nombre' || q.length < 3) return;
        porAnotar = false;
        var datos = new FormData();
        datos.append('q', q);
        fetch(buscador.dataset.anotarUrl, { method: 'POST', body: datos, keepalive: true, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .catch(function () {});
    };
    window.addEventListener('pagehide', anotar);

    var aplicar = function () {
        var conIa = modo === 'ia';
        var q = normalizar(input.value);
        var palabras = q ? q.split(/\s+/) : [];
        var compacto = q.replace(/\s+/g, '');
        var visibles = [];

        piezas.forEach(function (p) {
            var okCat = conIa || catActiva === '0' || p.dataset.cat === catActiva;
            var okTexto = conIa
                ? ia !== null && ia.indexOf(p.dataset.id) !== -1
                : palabras.every(function (w) { return p._nombre.indexOf(w) !== -1 || p._sku.indexOf(w) !== -1 || p._partes.indexOf(w) !== -1; })
                    || (compacto !== '' && esDeHueco(p._codigo, compacto));
            var okStock = !soloStock || p.dataset.stock !== '0';
            var ver = okCat && okTexto && okStock;
            p.hidden = !ver;
            p.style.order = conIa && ver ? ia.indexOf(p.dataset.id) : '';
            if (ver) visibles.push(p);
        });

        limpiar.hidden = input.value === '';
        if (chips) chips.hidden = conIa;
        if (recientes) recientes.hidden = conIa || input.value !== '';
        ejemplos.hidden = !conIa || !respuesta.hidden;
        // Con IA, si no hay piezas ya lo cuenta la respuesta; solo avisa si las esconde el filtro de stock
        vacio.hidden = visibles.length > 0 || (conIa && (!ia || !ia.length));
        vacioTexto.textContent = conIa ? 'Ninguna de las que ha elegido la IA tiene stock.' : 'No hay ninguna pieza que coincida.';
        preguntarVacio.hidden = conIa || input.value.trim().length < 3;
        contador.textContent = conIa && !ia ? '' : (visibles.length === 1 ? '1 pieza' : visibles.length + ' piezas');

        var url = new URL(window.location.href);
        input.value ? url.searchParams.set('q', input.value) : url.searchParams.delete('q');
        catActiva !== '0' ? url.searchParams.set('cat', catActiva) : url.searchParams.delete('cat');
        soloStock ? url.searchParams.set('stock', '1') : url.searchParams.delete('stock');
        conIa ? url.searchParams.set('modo', 'ia') : url.searchParams.delete('modo');
        history.replaceState(null, '', url);
    };

    var decir = function (texto, estado) {
        respuesta.hidden = false;
        respuesta.classList.toggle('pensando', estado === 'pensando');
        respuestaTexto.textContent = texto;
    };

    var quitarRespuesta = function () {
        turnoIa++;
        ia = null;
        respuesta.hidden = true;
    };

    var cambiarModo = function (nuevo) {
        modo = nuevo;
        quitarRespuesta();
        var conIa = modo === 'ia';
        botonesModo.forEach(function (b) {
            b.classList.toggle('activo', b.dataset.modo === modo);
            b.setAttribute('aria-pressed', b.dataset.modo === modo ? 'true' : 'false');
        });
        buscador.classList.toggle('con-ia', conIa);
        icono.className = 'bi ' + (conIa ? 'bi-stars' : 'bi-search');
        input.placeholder = conIa ? '¿Qué necesitas?' : 'Nombre, SK o hueco (E1H2)…';
        botonPreguntar.hidden = !conIa;
        aplicar();
    };

    var preguntar = function () {
        var q = input.value.trim();
        if (q.length < 3) {
            input.focus();
            return;
        }
        quitarRespuesta();
        var mio = turnoIa;
        input.blur();
        decir('Buscando entre las piezas…', 'pensando');
        aplicar();

        var datos = new FormData();
        datos.append('q', q);
        datos.append('stock', soloStock ? '1' : '0');

        fetch(buscador.dataset.preguntarUrl, { method: 'POST', body: datos, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                return r.json().then(function (d) {
                    if (!r.ok) throw { aviso: d.error };
                    return d;
                });
            })
            .then(function (d) {
                if (mio !== turnoIa) return;
                ia = d.piezas.map(String);
                decir(d.respuesta);
                aplicar();
            })
            .catch(function (e) {
                if (mio === turnoIa) decir((e && e.aviso) || 'No se ha podido preguntar. Prueba otra vez.');
            });
    };

    botonesModo.forEach(function (b) {
        b.addEventListener('click', function () {
            if (b.dataset.modo !== modo) cambiarModo(b.dataset.modo);
            input.focus();
        });
    });
    botonPreguntar.addEventListener('click', preguntar);
    preguntarVacio.addEventListener('click', function () {
        cambiarModo('ia');
        preguntar();
    });
    document.querySelectorAll('[data-ejemplo]').forEach(function (b) {
        b.addEventListener('click', function () {
            input.value = b.textContent.trim();
            preguntar();
        });
    });

    var vaciar = function () {
        quitarRespuesta();
        input.value = '';
        aplicar();
        input.focus();
    };
    document.querySelector('[data-respuesta-cerrar]').addEventListener('click', vaciar);
    limpiar.addEventListener('click', vaciar);

    input.addEventListener('input', function () {
        aplicar();
        porAnotar = true;
        clearTimeout(relojAnotar);
        relojAnotar = setTimeout(anotar, 2500);
    });
    input.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        if (modo === 'ia') {
            preguntar();
        } else {
            anotar();
            input.blur();
        }
    });

    if (recientes) {
        recientes.addEventListener('click', function (e) {
            var chip = e.target.closest('[data-reciente]');
            if (!chip) return;
            input.value = chip.textContent.trim();
            // Se busca en todas las categorías, como cuando se hizo
            var todas = chips && chips.querySelector('[data-cat="0"]');
            todas ? todas.click() : aplicar();
            porAnotar = true;
            anotar();
        });
    }

    if (chips) {
        chips.addEventListener('click', function (e) {
            var chip = e.target.closest('[data-cat]');
            if (!chip) return;
            chips.querySelectorAll('.activo').forEach(function (c) { c.classList.remove('activo'); });
            chip.classList.add('activo');
            catActiva = chip.dataset.cat;
            aplicar();
        });
    }

    if (botonStock) {
        botonStock.addEventListener('click', function () {
            soloStock = !soloStock;
            botonStock.classList.toggle('activo', soloStock);
            botonStock.setAttribute('aria-pressed', soloStock ? 'true' : 'false');
            aplicar();
        });
    }

    cambiarModo(new URLSearchParams(window.location.search).get('modo') === 'ia' ? 'ia' : 'nombre');

    if (window.matchMedia('(pointer: fine)').matches && !input.value) input.focus();
})();
