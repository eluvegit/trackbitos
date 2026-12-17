/*
 * Enlaces — sugerir etiquetas y categoría con IA. Lo usan el formulario normal
 * (crear/editar) y «Sin título». No guarda nada: solo rellena el formulario.
 *
 * Lo que hayas puesto tú manda: las etiquetas tuyas se conservan y solo se
 * propone categoría si no has marcado ninguna. Al volver a pedir se cambian
 * únicamente las que había puesto la IA.
 *
 * Espera en el formulario: #enTags, #enIa (botón), #enIaEstado, #enIaCat y los
 * campos titulo, extra y categorias[].
 *
 * enlacesIa({ form, ruta, url: () => string, auto: bool })
 *   auto: pedirlas sola la primera vez que el título queda escrito.
 * Devuelve { solo }: la pide sin pulsar el botón, si aún no has puesto etiquetas.
 */
window.enlacesIa = ({ form, ruta, url, auto = false }) => {
    const tags = form.querySelector('#enTags');
    const btn = form.querySelector('#enIa');
    const estado = form.querySelector('#enIaEstado');
    const estadoCat = form.querySelector('#enIaCat');
    const titulo = form.querySelector('[name="titulo"]');
    const notas = form.querySelector('[name="extra"]');
    const cats = [...form.querySelectorAll('[name="categorias[]"]')];
    let deIa = [], ultimaIa = null, pidiendo = false, autoHecho = false, otraVez = false;

    const partir = s => s.split(',').map(x => x.trim()).filter(Boolean);
    const decir = (txt, clase = '') => {
        estado.textContent = txt;
        estado.className = 'en-ia-estado' + (clase ? ' ' + clase : '');
    };
    const avisoCat = () => {
        const hay = cats.some(c => c.dataset.ia);
        estadoCat.innerHTML = hay ? '<i class="bi bi-stars"></i> Sugerida por IA: cámbiala si no encaja.' : '';
        estadoCat.className = 'en-ia-estado' + (hay ? ' e-info' : '');
    };

    async function sugerir() {
        if (pidiendo) return;
        if (!titulo.value.trim() && !notas.value.trim()) {
            decir('Escribe antes un título.', 'e-warn');
            titulo.focus();
            return;
        }
        pidiendo = true;
        btn.disabled = true;
        btn.classList.add('pensando');
        decir('Pensando etiquetas y categoría…');
        const fd = new FormData();
        fd.append('titulo', titulo.value);
        fd.append('url', url());
        fd.append('notas', notas.value);
        // Las que marcó la IA no cuentan como tuyas: puede cambiarlas.
        cats.filter(c => c.checked && !c.dataset.ia).forEach(c => fd.append('categorias[]', c.value));
        try {
            const r = await fetch(ruta, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json().catch(() => ({}));
            if (!r.ok || !Array.isArray(d.etiquetas)) throw new Error(d.error || 'No se pudieron sugerir etiquetas ahora.');

            // Si marcas una mientras piensa, la tuya se queda sola.
            const tuya = cats.some(c => c.checked && !c.dataset.ia);
            const propuestas = tuya ? [] : (d.categorias || []).map(String);
            cats.filter(c => c.dataset.ia).forEach(c => { c.checked = false; delete c.dataset.ia; });
            cats.filter(c => propuestas.includes(c.value) && !c.dataset.quitada).forEach(c => { c.checked = true; c.dataset.ia = '1'; });
            avisoCat();

            if (!d.etiquetas.length) { decir('No se le ocurre ninguna clara con tan poca información.'); return; }
            const tuyas = partir(tags.value).filter(t => !deIa.includes(t));
            const ya = new Set(tuyas.map(t => t.toLowerCase()));
            deIa = d.etiquetas.filter(t => !ya.has(t.toLowerCase()));
            tags.value = [...tuyas, ...deIa].join(', ');
            ultimaIa = tags.value;
            if (!deIa.length) { decir('Las que sugiere ya las tienes puestas.'); return; }
            estado.innerHTML = '<i class="bi bi-stars"></i> Sugeridas por IA: cámbialas o bórralas si no encajan.';
            estado.className = 'en-ia-estado e-info';
        } catch (e) {
            decir(e.message, 'e-bad');
        } finally {
            pidiendo = false;
            btn.disabled = false;
            btn.classList.remove('pensando');
            if (otraVez) { otraVez = false; solo(); }
        }
    }

    function solo() {
        if (pidiendo) { otraVez = true; return; } // cambió la URL mientras pensaba
        if (!titulo.value.trim() || partir(tags.value).some(t => !deIa.includes(t))) return;
        autoHecho = true;
        sugerir();
    }

    cats.forEach(c => c.addEventListener('change', () => {
        if (!c.checked && c.dataset.ia) c.dataset.quitada = '1'; // no volver a proponerla
        delete c.dataset.ia;
        avisoCat();
    }));
    btn.addEventListener('click', sugerir);
    // Si tocas las etiquetas a mano, el aviso de «sugeridas» deja de aplicar.
    tags.addEventListener('input', () => { if (ultimaIa !== null && tags.value !== ultimaIa) { decir(''); ultimaIa = null; } });
    if (auto) {
        titulo.addEventListener('blur', () => {
            if (autoHecho || !titulo.value.trim() || tags.value.trim() !== '') return;
            solo();
        });
    }
    return { solo };
};

/*
 * Lo que cuenta el propio enlace (miniatura, autor, texto original), en #enInfo.
 * Si el título está vacío lo rellena con el original; uno tuyo no se toca.
 *
 * enlacesInfo({ form, ruta, url: () => string, campoUrl?: input que se vigila, alLlegar?: () => void })
 */
window.enlacesInfo = ({ form, ruta, url, campoUrl = null, alLlegar = null }) => {
    const caja = form.querySelector('#enInfo');
    const titulo = form.querySelector('[name="titulo"]');
    let ultima = '', puesto = null, espera = null;

    async function mirar() {
        const u = url().trim();
        if (u === ultima) return;
        ultima = u;
        caja.hidden = true;
        if (!/^https?:\/\/[^\s/]+\.[^\s]+/i.test(u)) return;
        caja.textContent = 'Mirando el enlace…';
        caja.hidden = false;
        const fd = new FormData();
        fd.append('url', u);
        let d = {};
        try {
            d = await fetch(ruta, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
        } catch { /* sin información se guarda igual */ }
        if (u !== ultima) return; // ya has puesto otra URL
        caja.hidden = !d.ok;
        if (!d.ok) return;
        caja.innerHTML = d.html;
        if (d.titulo && (!titulo.value.trim() || titulo.value === puesto)) titulo.value = puesto = d.titulo;
        if (alLlegar) alLlegar();
    }

    if (campoUrl) campoUrl.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(mirar, 500); });
    mirar();
};
