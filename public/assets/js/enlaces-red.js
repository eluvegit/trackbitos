/* Enlaces › Descubre: marcas, cruces, frentes, mover de grupo y la pregunta a la IA. */
(function () {
    const sec = document.querySelector('.er-sec');
    if (!sec) return;
    const base = sec.dataset.base;
    const $ = (id) => document.getElementById(id);

    async function post(ruta, datos) {
        const r = await fetch(base + ruta, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams(datos || {}),
        });
        const j = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(j.error || 'No se ha podido guardar. Prueba otra vez.');
        return j;
    }

    /* Aviso breve, con deshacer opcional. */
    let toast, reloj;
    function avisa(texto, deshacer) {
        if (!toast) {
            toast = document.createElement('div');
            toast.className = 'fv en-toast';
            toast.setAttribute('role', 'status');
            document.body.appendChild(toast);
        }
        toast.textContent = texto;
        if (deshacer) {
            const b = document.createElement('button');
            b.type = 'button';
            b.textContent = 'Deshacer';
            b.onclick = () => { toast.hidden = true; deshacer(); };
            toast.appendChild(b);
        }
        toast.hidden = false;
        clearTimeout(reloj);
        reloj = setTimeout(() => { toast.hidden = true; }, deshacer ? 7000 : 4000);
    }
    const falla = (e) => avisa(e.message);

    /* Enlaces nuevos aún sin grupo: una tanda por detrás, sin molestar. */
    if (+sec.dataset.pendientes > 0) {
        post('/colocar').then((j) => {
            if (j.colocados) avisa(j.colocados === 1 ? 'He colocado 1 enlace nuevo en su grupo.' : 'He colocado ' + j.colocados + ' enlaces nuevos en sus grupos.');
        }).catch(() => { /* ya se hará en otra visita o desde «Sin grupo» */ });
    }

    /* Preguntar a la IA tarda: botón ocupado, texto que cambia y salto al resultado. */
    async function piensa(boton, estado, ruta, datos) {
        if (boton.disabled) return;
        const pasos = ['Mirando entre todo lo que tienes…', 'Eligiendo lo que te sirve…', 'Ya casi está…'];
        let n = 0;
        estado.classList.remove('mal');
        estado.textContent = pasos[0];
        boton.disabled = true;
        boton.classList.add('er-pensando');
        const t = setInterval(() => { estado.textContent = pasos[Math.min(++n, pasos.length - 1)]; }, 7000);
        try {
            const j = await post(ruta, datos);
            location.href = j.url;
            return;
        } catch (e) {
            estado.classList.add('mal');
            estado.textContent = e.message;
        } finally {
            clearInterval(t);
        }
        boton.disabled = false;
        boton.classList.remove('er-pensando');
    }
    // Al volver atrás, el navegador puede enseñar la página con el botón aún ocupado.
    addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('.er-pensando').forEach((b) => { b.disabled = false; b.classList.remove('er-pensando'); });
        document.querySelectorAll('.er-estado').forEach((x) => { x.textContent = ''; });
    });

    /* ---------- marcas ---------- */
    function pintaMarca(id, marca) {
        document.querySelectorAll('.er-item[data-item="' + id + '"]').forEach((it) => {
            it.classList.remove('m-sirvio', 'm-sabido', 'm-no');
            if (marca) it.classList.add('m-' + marca);
            it.querySelectorAll('[data-marca]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.marca === marca ? 'true' : 'false'));
        });
    }

    /* ---------- mover de grupo ---------- */
    const dlg = $('erMover');
    let moviendo = null;
    async function mueve(a) {
        const { item, de } = moviendo;
        dlg.close();
        try {
            await post('/enlace/' + item.dataset.item + '/mover', { de: de, a: a });
            item.remove();
            avisa(a ? 'Movido.' : 'Quitado del grupo.');
        } catch (e) { falla(e); }
    }

    document.addEventListener('click', async (ev) => {
        const b = ev.target.closest('button');
        if (!b) return;

        if (b.dataset.marca) {
            const id = b.closest('.er-item').dataset.item;
            const nueva = b.getAttribute('aria-pressed') === 'true' ? '' : b.dataset.marca;
            try { pintaMarca(id, (await post('/enlace/' + id + '/marca', { marca: nueva })).marca); } catch (e) { falla(e); }
        } else if (b.dataset.mover !== undefined) {
            moviendo = { item: b.closest('.er-item'), de: +b.dataset.mover };
            dlg.querySelector('[data-mover-quitar]').hidden = !moviendo.de;
            if (moviendo.de) $('erMoverA').value = moviendo.de;
            dlg.showModal();
        } else if (b.matches('[data-mover-ok]')) {
            const a = +$('erMoverA').value;
            if (a === moviendo.de) dlg.close(); else mueve(a);
        } else if (b.matches('[data-mover-quitar]')) {
            mueve(0);
        } else if (b.matches('[data-colocar]')) {
            // Por tandas de 20 hasta acabar; se para si una tanda no avanza.
            if (b.disabled) return;
            const estado = b.parentElement.querySelector('.er-estado');
            let colocados = 0, sueltos = 0, leidos = 0, quedan = 0;
            b.disabled = true;
            b.classList.add('er-pensando');
            estado.classList.remove('mal');
            try {
                for (;;) {
                    estado.textContent = 'Leyendo y colocando… ' + (colocados + sueltos + leidos ? colocados + ' colocados, ' + leidos + ' leídos · quedan ' + quedan : '');
                    const j = await post('/colocar');
                    colocados += j.colocados;
                    sueltos += j.sueltos;
                    leidos += j.leidos;
                    quedan = j.quedan;
                    if (!j.quedan || !(j.colocados + j.sueltos + j.leidos)) break;
                }
                location.reload();
                return;
            } catch (e) {
                estado.classList.add('mal');
                estado.textContent = e.message + (colocados + sueltos ? ' (llevaba ' + (colocados + sueltos) + ')' : '');
            }
            b.disabled = false;
            b.classList.remove('er-pensando');
        } else if (b.dataset.cruceEstado) {
            const c = b.closest('[data-cruce]');
            const ruta = '/cruces/' + c.dataset.cruce + '/estado';
            const estaba = c.classList.contains('guardado') ? 'guardado' : '';
            try {
                if (b.dataset.cruceEstado === 'descartado') {
                    await post(ruta, { estado: 'descartado' });
                    c.hidden = true;
                    c.style.display = 'none';
                    avisa('Cruce descartado.', () => post(ruta, { estado: estaba }).then(() => { c.hidden = false; c.style.display = ''; }).catch(falla));
                } else {
                    const on = !estaba;
                    await post(ruta, { estado: on ? 'guardado' : '' });
                    c.classList.toggle('guardado', on);
                    b.setAttribute('aria-pressed', on);
                    b.querySelector('.bi').className = 'bi bi-bookmark' + (on ? '-fill' : '');
                }
            } catch (e) { falla(e); }
        } else if (b.dataset.frenteEstado) {
            const ruta = '/frente/' + b.dataset.id + '/estado';
            try {
                await post(ruta, { estado: b.dataset.frenteEstado });
                if (b.dataset.ir) location.href = b.dataset.ir;
                else if (b.hasAttribute('data-recarga')) location.reload();
                else (b.closest('.er-prop') || b.closest('.er-fila')).remove();
            } catch (e) { falla(e); }
        } else if (b.dataset.pensar) {
            piensa(b, b.parentElement.querySelector('.er-estado'), '/frente/' + b.dataset.pensar + '/pensar');
        } else if (b.dataset.frente) {
            const id = b.dataset.frente;
            document.querySelectorAll('[data-frente]').forEach((x) => {
                x.classList.toggle('on', x === b);
                x.setAttribute('aria-selected', x === b);
            });
            document.querySelectorAll('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== id; });
            try { localStorage.setItem('er-frente', id); } catch (e) { /* sin almacenamiento */ }
        }
    });

    /* Vuelve al frente que se miró la última vez. */
    try {
        const ult = localStorage.getItem('er-frente');
        const b = ult && document.querySelector('[data-frente="' + CSS.escape(ult) + '"]');
        if (b) b.click();
    } catch (e) { /* sin almacenamiento */ }

    /* ---------- ¿qué tienes entre manos? ---------- */
    const form = $('erPide');
    if (form) {
        const txt = $('erTexto');
        const vivo = $('erVivo');
        let espera, turno = 0;
        form.addEventListener('submit', (e) => {
            e.preventDefault();
            if (txt.value.trim().length < 4) { txt.focus(); return; }
            piensa(form.querySelector('button'), form.querySelector('.er-estado'), '/consultar', { texto: txt.value });
        });
        txt.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); }
        });
        txt.addEventListener('input', () => {
            clearTimeout(espera);
            const q = txt.value.trim();
            const t = ++turno;
            if (q.length < 3) { vivo.hidden = true; vivo.innerHTML = ''; return; }
            espera = setTimeout(async () => {
                try {
                    const r = await fetch(base + '/buscar?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!r.ok || t !== turno) return;
                    const html = await r.text();
                    if (t === turno) { vivo.innerHTML = html; vivo.hidden = false; }
                } catch (e) { /* sin red: la búsqueda en vivo es un extra */ }
            }, 300);
        });
    }
})();
