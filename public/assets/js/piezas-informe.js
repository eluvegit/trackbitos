/* Informe de impresas: dibuja lo de window.INFORME en imágenes para compartir. */
(function () {
    'use strict';
    var D = window.INFORME, raiz = document.getElementById('informe');
    if (!D || !raiz) return;

    var ANCHO = 1080, ALTO_MAX = 1900, MARGEN = 48, HUECO = 20;
    var LETRA = '"Geist", system-ui, "Segoe UI", Arial, sans-serif';
    var GRUPOS = {
        nuevas: { titulo: 'Piezas nuevas', sub: 'Impresas por primera vez', color: '#d9480f', suave: '#fff1e8', cols: 3, letra: 26 },
        extra: { titulo: 'Material extra', sub: 'Más copias de piezas que ya se habían impreso', color: '#475569', suave: '#eef1f5', cols: 4, letra: 21 }
    };

    var q = function (s) { return raiz.querySelector(s); };
    var aviso = q('[data-inf-aviso]'), paginas = q('[data-inf-paginas]'), check = q('[data-inf-extra]');
    var bCompartir = q('[data-inf-compartir]'), bDescargar = q('[data-inf-descargar]'), bPdf = q('[data-inf-pdf]'), bTexto = q('[data-inf-texto]');
    var fotos = {}, ficheros = [], urls = [], entero = null, vuelta = 0;

    var impresion = document.createElement('div');
    impresion.className = 'inf-impresion';
    document.body.appendChild(impresion);

    function grupos() {
        return ['nuevas', 'extra'].filter(function (g) {
            return D[g].length && (g === 'nuevas' || !check || check.checked);
        });
    }
    function unidades(lista) { return lista.reduce(function (t, p) { return t + p.n; }, 0); }
    function cuenta(lista) {
        var u = unidades(lista);
        return lista.length + (lista.length === 1 ? ' pieza' : ' piezas') + ' · ' + u + (u === 1 ? ' unidad' : ' unidades');
    }

    function cargar(p) {
        return new Promise(function (listo) {
            if (!p.img || fotos[p.vid]) return listo();
            var im = new Image();
            im.onload = function () { fotos[p.vid] = im; listo(); };
            im.onerror = function () { listo(); };
            im.src = p.img;
        });
    }

    // El nombre sale entero: tantas líneas como haga falta, partiendo palabras larguísimas.
    function partir(ctx, texto, ancho) {
        var lineas = [], linea = '';
        texto.split(/\s+/).forEach(function (palabra) {
            var junta = linea ? linea + ' ' + palabra : palabra;
            if (ctx.measureText(junta).width <= ancho) { linea = junta; return; }
            if (linea) lineas.push(linea);
            while (ctx.measureText(palabra).width > ancho && palabra.length > 1) {
                var n = palabra.length - 1;
                while (n > 1 && ctx.measureText(palabra.slice(0, n)).width > ancho) n--;
                lineas.push(palabra.slice(0, n));
                palabra = palabra.slice(n);
            }
            linea = palabra;
        });
        if (linea) lineas.push(linea);
        return lineas;
    }

    function caja(ctx, x, y, w, h, r, color) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
        ctx.fillStyle = color;
        ctx.fill();
    }

    function escribir(ctx, texto, x, y, tam, peso, color, alinear) {
        ctx.font = peso + ' ' + tam + 'px ' + LETRA;
        ctx.fillStyle = color;
        ctx.textAlign = alinear || 'left';
        ctx.textBaseline = 'middle';
        ctx.fillText(texto, x, y);
    }

    // Reparte cabeceras y filas de piezas en páginas, sin partir una fila.
    function componer(ctx) {
        var hojas = [], hoja;
        function nueva() { hoja = { alto: hojas.length ? 100 : 170, partes: [] }; hojas.push(hoja); }
        function poner(parte) { parte.y = hoja.alto; hoja.partes.push(parte); hoja.alto += parte.alto; }
        nueva();
        grupos().forEach(function (g) {
            var G = GRUPOS[g], ancho = (ANCHO - 2 * MARGEN - HUECO * (G.cols - 1)) / G.cols;
            for (var i = 0; i < D[g].length; i += G.cols) {
                ctx.font = '600 ' + G.letra + 'px ' + LETRA;
                var fila = D[g].slice(i, i + G.cols).map(function (p) { return { p: p, lineas: partir(ctx, p.nombre, ancho - 28) }; });
                var maximo = Math.max.apply(null, fila.map(function (f) { return f.lineas.length; }));
                var tarjeta = ancho + 24 + maximo * G.letra * 1.25;
                var cabecera = i === 0 ? 124 : 0;
                if (hoja.partes.length && hoja.alto + cabecera + tarjeta + HUECO + 20 > ALTO_MAX) {
                    nueva();
                    if (!cabecera) poner({ g: g, sigue: true, alto: 124 });
                }
                if (cabecera) poner({ g: g, alto: 124 });
                poner({ g: g, fila: fila, ancho: ancho, tarjeta: tarjeta, alto: tarjeta + HUECO });
            }
        });
        return hojas;
    }

    function pintarTarjeta(ctx, f, G, x, y, w, h) {
        caja(ctx, x, y, w, h, 18, G.suave);
        var im = fotos[f.p.vid], lado = w - 16;
        caja(ctx, x + 8, y + 8, lado, lado, 12, '#ffffff');
        if (im) {
            var e = Math.min(lado / im.naturalWidth, lado / im.naturalHeight), iw = im.naturalWidth * e, ih = im.naturalHeight * e;
            ctx.drawImage(im, x + 8 + (lado - iw) / 2, y + 8 + (lado - ih) / 2, iw, ih);
        } else {
            escribir(ctx, 'Sin foto', x + w / 2, y + 8 + lado / 2, 22, 400, '#94a3b8', 'center');
        }
        var txt = '×' + f.p.n;
        ctx.font = '700 30px ' + LETRA;
        var bw = Math.max(64, ctx.measureText(txt).width + 28);
        caja(ctx, x + w - 16 - bw, y + 16, bw, 48, 24, G.color);
        escribir(ctx, txt, x + w - 16 - bw / 2, y + 41, 30, 700, '#ffffff', 'center');
        f.lineas.forEach(function (l, i) {
            escribir(ctx, l, x + 14, y + w + 6 + (i + .5) * G.letra * 1.25, G.letra, 600, '#0f172a');
        });
    }

    function pintar(hoja, n, total) {
        var c = document.createElement('canvas'), ctx = c.getContext('2d');
        c.width = ANCHO;
        c.height = Math.ceil(hoja.alto + 28);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, c.width, c.height);
        if (n === 0) {
            escribir(ctx, 'Impreso el ' + D.fecha, MARGEN, 78, 52, 700, '#0f172a');
            escribir(ctx, grupos().map(function (g) { return GRUPOS[g].titulo + ': ' + unidades(D[g]) + ' uds'; }).join('   ·   '), MARGEN, 134, 27, 400, '#475569');
        } else {
            escribir(ctx, 'Impreso el ' + D.fecha, MARGEN, 58, 30, 600, '#475569');
        }
        if (total > 1) escribir(ctx, (n + 1) + '/' + total, ANCHO - MARGEN, n === 0 ? 134 : 58, 27, 500, '#64748b', 'right');

        hoja.partes.forEach(function (p) {
            var G = GRUPOS[p.g];
            if (p.fila) {
                p.fila.forEach(function (f, i) { pintarTarjeta(ctx, f, G, MARGEN + i * (p.ancho + HUECO), p.y, p.ancho, p.tarjeta); });
                return;
            }
            caja(ctx, MARGEN, p.y + 12, ANCHO - 2 * MARGEN, 92, 18, G.color);
            escribir(ctx, G.titulo + (p.sigue ? ' (sigue)' : ''), MARGEN + 24, p.y + 45, 36, 700, '#ffffff');
            escribir(ctx, G.sub, MARGEN + 24, p.y + 82, 21, 400, '#ffffff');
            escribir(ctx, cuenta(D[p.g]), ANCHO - MARGEN - 24, p.y + 45, 25, 600, '#ffffff', 'right');
        });
        return c;
    }

    function texto() {
        return ['Impreso el ' + D.fecha].concat(grupos().map(function (g) {
            return '\n*' + (g === 'nuevas' ? '🆕 ' : '📦 ') + GRUPOS[g].titulo + '* (' + cuenta(D[g]) + ')\n'
                + D[g].map(function (p) { return '• ' + p.nombre + ' ×' + p.n; }).join('\n');
        })).join('\n');
    }

    function aFichero(lienzo, cola) {
        return new Promise(function (listo, mal) {
            lienzo.toBlob(function (b) {
                if (!b) return mal(new Error('imagen vacía'));
                listo(new File([b], 'impresas-' + D.dia + cola + '.jpg', { type: 'image/jpeg' }));
            }, 'image/jpeg', .9);
        });
    }

    // Todas las páginas en una sola imagen: los navegadores bloquean varias
    // descargas con un toque, así que «Descargar» baja siempre un fichero.
    function juntar(lienzos) {
        var alto = lienzos.reduce(function (t, l) { return t + l.height; }, 0);
        var e = Math.min(1, 15000 / alto), c = document.createElement('canvas'), ctx = c.getContext('2d'), y = 0;
        c.width = Math.round(ANCHO * e);
        c.height = Math.round(alto * e);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, c.width, c.height);
        lienzos.forEach(function (l) { ctx.drawImage(l, 0, y * e, c.width, l.height * e); y += l.height; });
        return c;
    }

    function enlaceDescarga(url, fichero, texto) {
        var a = document.createElement('a');
        a.href = url;
        a.download = fichero.name;
        a.className = 'fv-btn';
        a.innerHTML = '<i class="bi bi-download"></i> ' + texto;
        return a;
    }

    function generar() {
        var esta = ++vuelta;
        [bCompartir, bDescargar, bPdf].forEach(function (b) { b.disabled = true; });
        aviso.textContent = 'Preparando el informe…';
        aviso.hidden = false;
        var letras = document.fonts && document.fonts.load
            ? Promise.all(['400', '600', '700'].map(function (p) { return document.fonts.load(p + ' 30px "Geist"'); })).catch(function () {})
            : null;

        Promise.all([letras].concat(D.nuevas.concat(D.extra).map(cargar))).then(function () {
            var hojas = componer(document.createElement('canvas').getContext('2d'));
            var lienzos = hojas.map(function (h, i) { return pintar(h, i, hojas.length); });
            return Promise.all(lienzos.map(function (l, i) { return aFichero(l, lienzos.length > 1 ? '-' + (i + 1) : ''); })
                .concat(lienzos.length > 1 ? aFichero(juntar(lienzos), '-completo') : []));
        }).then(function (nuevos) {
            if (esta !== vuelta) return;
            urls.forEach(function (u) { URL.revokeObjectURL(u); });
            if (entero) URL.revokeObjectURL(entero.url);
            var todo = nuevos.length > 1 ? nuevos.pop() : nuevos[0];
            entero = { fichero: todo, url: URL.createObjectURL(todo) };
            ficheros = nuevos;
            urls = ficheros.map(function (f) { return URL.createObjectURL(f); });
            [paginas, impresion].forEach(function (sitio) {
                sitio.replaceChildren.apply(sitio, urls.map(function (u, i) {
                    var im = new Image();
                    im.src = u;
                    im.alt = 'Informe del ' + D.fecha + ', página ' + (i + 1) + ' de ' + urls.length;
                    if (sitio === impresion || urls.length < 2) return im;
                    var hoja = document.createElement('div');
                    hoja.className = 'inf-hoja';
                    hoja.append(im, enlaceDescarga(u, ficheros[i], 'Descargar solo esta (' + (i + 1) + '/' + urls.length + ')'));
                    return hoja;
                }));
            });
            aviso.hidden = true;
            bCompartir.hidden = !(navigator.canShare && navigator.canShare({ files: ficheros }));
            [bCompartir, bDescargar, bPdf].forEach(function (b) { b.disabled = false; });
        }).catch(function () {
            if (esta === vuelta) aviso.textContent = 'No se ha podido preparar la imagen. Puedes usar «Copiar texto».';
        });
    }

    bCompartir.addEventListener('click', function () {
        navigator.share({ files: ficheros, title: 'Impreso el ' + D.fecha }).catch(function (e) {
            if (e.name === 'AbortError') return;
            aviso.textContent = 'No se ha podido compartir. Usa «Descargar» y envía las imágenes.';
            aviso.hidden = false;
        });
    });
    bDescargar.addEventListener('click', function () {
        var a = enlaceDescarga(entero.url, entero.fichero, '');
        a.hidden = true;
        document.body.appendChild(a);
        a.click();
        a.remove();
    });
    bPdf.addEventListener('click', function () { window.print(); });
    bTexto.addEventListener('click', function () {
        var antes = bTexto.innerHTML;
        Promise.resolve().then(function () { return navigator.clipboard.writeText(texto()); }).then(function () {
            bTexto.textContent = 'Copiado';
            setTimeout(function () { bTexto.innerHTML = antes; }, 1500);
        }).catch(function () {
            aviso.textContent = 'El navegador no ha dejado copiar el texto.';
            aviso.hidden = false;
        });
    });
    if (check) check.addEventListener('change', generar);

    generar();
})();
