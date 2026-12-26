/*
 * «Tira del hilo»: al abrir un enlace (o con su botón) aparece debajo con qué conecta.
 * Vale en la lista (.en-item), en Descubre (.er-item) y en paneles fijos
 * (.en-hilo.fijo: página de notas y repaso). La URL va en data-url del <script>.
 */
(() => {
    const URL_HILO = document.currentScript.dataset.url;
    const FILA = '.en-item, .er-item';
    const idDe = fila => fila.dataset.id || fila.dataset.item;

    function preparar(panel) {
        const pila = panel.pila || [];
        const atras = panel.querySelector('[data-hilo-atras]');
        if (atras) atras.hidden = pila.length < 2;
    }

    async function cargar(panel, id) {
        const mio = panel.turno = (panel.turno || 0) + 1;
        panel.classList.add('en-cargando');
        let html = null;
        try {
            const r = await fetch(URL_HILO + '/' + id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (r.ok && !r.redirected) html = await r.text();
        } catch (e) { /* sin conexión: se avisa abajo */ }
        if (mio !== panel.turno) return false;
        panel.classList.remove('en-cargando');
        if (html === null) {
            if (!panel.querySelector('.en-hilo-fallo')) panel.insertAdjacentHTML('beforeend', '<p class="en-hilo-nada en-hilo-fallo">No he podido buscarlo. Prueba otra vez.</p>');
            return false;
        }
        panel.innerHTML = html;
        return true;
    }

    async function ir(panel, id) {
        id = String(id);
        // Un panel pintado por el servidor ya enseña un enlace: cuenta como primer paso.
        const pila = panel.pila || (panel.dataset.id && panel.dataset.id !== id ? [panel.dataset.id] : []);
        if (!await cargar(panel, id)) return;
        panel.pila = pila[pila.length - 1] === id ? pila : [...pila, id];
        preparar(panel);
    }

    async function atras(panel) {
        const pila = (panel.pila || []).slice(0, -1);
        if (!pila.length || !await cargar(panel, pila[pila.length - 1])) return;
        panel.pila = pila;
        preparar(panel);
    }

    function abrir(fila, alternar) {
        const suyo = fila.nextElementSibling?.matches('.en-hilo:not(.fijo)') ? fila.nextElementSibling : null;
        if (suyo) { if (alternar) suyo.remove(); return; }
        document.querySelectorAll('.en-hilo:not(.fijo)').forEach(p => p.remove()); // uno a la vez
        const panel = document.createElement('div');
        panel.className = 'en-hilo';
        panel.innerHTML = '<p class="en-hilo-nada">Buscando con qué conecta…</p>';
        fila.after(panel);
        ir(panel, idDe(fila));
    }

    function alPulsar(e) {
        const panel = e.target.closest('.en-hilo');
        if (panel) {
            const paso = e.target.closest('[data-hilo-ir]');
            if (paso) ir(panel, paso.dataset.hiloIr); // si es el título, además se abre en otra pestaña
            else if (e.target.closest('[data-hilo-atras]')) atras(panel);
            else if (e.target.closest('[data-hilo-cerrar]')) panel.remove();
            return;
        }
        const fila = e.target.closest(FILA);
        if (!fila || !idDe(fila)) return;
        if (e.target.closest('[data-hilo]')) abrir(fila, true);
        else if (e.target.closest('.en-titulo, .er-t, .en-mini')) abrir(fila, false);
    }

    document.addEventListener('click', alPulsar);
    document.addEventListener('auxclick', e => { if (e.button === 1 && e.target.closest('a')) alPulsar(e); });
})();
