(function () {
    var URL_REL = document.currentScript.dataset.url;
    var dlg, campo, cuerpo, enCurso, espera;

    function crear() {
        dlg = document.createElement('dialog');
        dlg.className = 'rl';
        dlg.setAttribute('aria-label', 'Relacionado');
        dlg.innerHTML = '<div class="rl-caja"><form class="rl-q" role="search"><i class="bi bi-magic"></i>'
            + '<input type="search" autocomplete="off" placeholder="¿Sobre qué busco?" aria-label="Buscar en todos los módulos">'
            + '<button type="button" class="rl-x" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button></form><div class="rl-cuerpo" aria-live="polite"></div></div>';
        document.body.appendChild(dlg);
        campo = dlg.querySelector('input');
        cuerpo = dlg.querySelector('.rl-cuerpo');
        dlg.querySelector('form').addEventListener('submit', function (e) { e.preventDefault(); escribir(0); });
        campo.addEventListener('input', function () { escribir(300); });
        dlg.addEventListener('click', function (e) {
            if (e.target === dlg || e.target.closest('.rl-x')) return dlg.close();
            var mas = e.target.closest('[data-rl-mas]');
            if (mas) {
                mas.parentNode.querySelectorAll('.rl-fila[hidden]').forEach(function (f) { f.hidden = false; });
                mas.remove();
            }
        });
        dlg.addEventListener('close', function () { clearTimeout(espera); if (enCurso) enCurso.abort(); });
    }

    function aviso(t) {
        cuerpo.innerHTML = '<p class="rl-vacio"></p>';
        cuerpo.firstChild.textContent = t;
    }

    function escribir(ms) {
        clearTimeout(espera);
        espera = setTimeout(function () {
            var q = campo.value.trim();
            if (q) return cargar('q=' + encodeURIComponent(q), false);
            if (enCurso) enCurso.abort();
            cuerpo.removeAttribute('aria-busy');
            aviso('Escribe un tema y busco en todos los módulos.');
        }, ms);
    }

    function cargar(query, rellenar) {
        if (enCurso) enCurso.abort();
        var yo = enCurso = new AbortController();
        cuerpo.setAttribute('aria-busy', 'true');
        fetch(URL_REL + '?' + query, { signal: yo.signal, credentials: 'same-origin' }).then(function (r) {
            if (r.redirected) { location.reload(); throw new DOMException('', 'AbortError'); }
            if (!r.ok) throw new Error(r.status);
            return r.text();
        }).then(function (html) {
            cuerpo.innerHTML = html;
            cuerpo.scrollTop = 0;
            cuerpo.removeAttribute('aria-busy');
            var t = cuerpo.querySelector('[data-rl-texto]');
            if (rellenar && t) campo.value = t.dataset.rlTexto;
        }).catch(function (e) {
            if (e.name === 'AbortError') return;
            cuerpo.removeAttribute('aria-busy');
            aviso('No he podido buscar. Inténtalo otra vez.');
        });
    }

    function abrir(de) {
        if (!dlg) crear();
        clearTimeout(espera);
        campo.value = '';
        if (!dlg.open) { cuerpo.innerHTML = ''; dlg.showModal(); }
        if (de) { dlg.querySelector('.rl-x').focus(); return cargar('de=' + encodeURIComponent(de), true); }
        campo.value = new URLSearchParams(location.search).get('q') || '';
        campo.focus();
        escribir(0);
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-rel]');
        if (!b) return;
        e.preventDefault();
        var de = b.dataset.rel;
        if (b.hasAttribute('data-rel-cab') && de === 'apartados') {
            var cat = document.querySelector('.jn-cat.abierta[data-cat]');
            if (cat) de = 'categoria:' + cat.dataset.cat;
        }
        abrir(de);
    });
})();
