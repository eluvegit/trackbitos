/* Inspiración: galería (filtros, ficha, subir, clasificar) y tablero libre. */
(function () {
  'use strict';
  const C = window.INSP;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  async function pedir(ruta, cuerpo) {
    const op = { headers: { 'X-Requested-With': 'XMLHttpRequest' } };
    if (cuerpo !== undefined) {
      op.method = 'POST';
      if (cuerpo instanceof FormData) op.body = cuerpo;
      else { op.headers['Content-Type'] = 'application/json'; op.body = JSON.stringify(cuerpo); }
    }
    let r, d = null;
    try { r = await fetch(C.base + ruta, op); } catch (e) { throw new Error('No hay conexión.'); }
    try { d = await r.json(); } catch (e) { /* no era JSON */ }
    if (!r.ok || !d) throw new Error((d && d.error) || (r.redirected ? 'Se ha cerrado la sesión: recarga la página.' : 'Algo ha fallado (' + r.status + ').'));
    return d;
  }

  $$('dialog').forEach(d => {
    d.addEventListener('click', e => { if (e.target === d || e.target.closest('[data-cancelar], [data-cerrar]')) d.close(); });
  });

  /* ------------------------------------------------------- «Llevar a…» */
  const dLlevar = $('#inLlevar');
  let destinos = null, llevarIds = [], destino = 'tablero', alLlevar = null;

  function opciones(sel, lista, primera) {
    sel.replaceChildren(...(primera ? [new Option(primera[1], primera[0])] : []), ...lista.map(x => new Option(x.nombre, x.id)));
  }
  function pintarDestino() {
    const f = $('form', dLlevar), esT = destino === 'tablero';
    $$('[data-destino]', dLlevar).forEach(b => b.setAttribute('aria-pressed', b.dataset.destino === destino));
    $('[data-rotulo]', dLlevar).textContent = { tablero: 'Tablero', sesion: 'Sesión', toma: 'Rodaje' }[destino];
    const lista = { tablero: destinos.tableros.filter(t => +t.id !== C.tablero), sesion: destinos.sesiones, toma: destinos.rodajes }[destino];
    opciones(f.id, lista, esT ? ['0', '+ Tablero nuevo'] : null);
    if (esT && lista.length) f.id.value = lista[0].id;
    pintarHijo();
    $('.rc-ayuda', dLlevar).textContent = lista.length || esT ? (esT ? '' : 'Se copian: aquí siguen igual.') : 'No hay ninguno todavía.';
  }
  function pintarHijo() {
    const f = $('form', dLlevar), caja = $('[data-hijo]', dLlevar);
    $('[data-nombre]', dLlevar).hidden = !(destino === 'tablero' && f.id.value === '0');
    caja.hidden = destino === 'tablero';
    if (caja.hidden) return;
    const p = (destino === 'sesion' ? destinos.sesiones : destinos.rodajes).find(x => String(x.id) === f.id.value);
    $('span', caja).textContent = destino === 'sesion' ? 'Situación' : 'Toma';
    opciones(f.hijo, p ? p.hijos : [], destino === 'sesion' ? ['', 'Moodboard general'] : null);
  }
  async function llevar(ids, hecho) {
    llevarIds = ids; alLlevar = hecho;
    try { destinos = await pedir('/destinos'); } catch (e) { return avisar(e.message, true); }
    $('#inLlevarT').textContent = ids.length === 1 ? 'Llevar la imagen a…' : 'Llevar ' + ids.length + ' imágenes a…';
    pintarDestino();
    dLlevar.showModal();
  }
  if (dLlevar) {
    dLlevar.addEventListener('click', e => { const b = e.target.closest('[data-destino]'); if (b) { destino = b.dataset.destino; pintarDestino(); } });
    $('form', dLlevar).id.addEventListener('change', pintarHijo);
    $('form', dLlevar).addEventListener('submit', async e => {
      e.preventDefault();
      const f = e.target, b = $('[type=submit]', f);
      b.disabled = true;
      try {
        const r = await pedir('/llevar', { ids: llevarIds, destino, id: f.id.value, hijo: f.hijo.value, nombre: f.nombre.value });
        dLlevar.close();
        f.nombre.value = '';
        avisar(r.n ? (r.n === 1 ? '1 imagen llevada. ' : r.n + ' imágenes llevadas. ') : 'Ya estaban todas. ', false, { url: r.url, texto: 'Ver ' + r.sitio });
        if (alLlevar) alLlevar();
      } catch (err) { $('.rc-ayuda', dLlevar).textContent = err.message; }
      b.disabled = false;
    });
  }

  /* -------------------------------------------------------------- aviso */
  const estado = $('#inEstado');
  function avisar(texto, mal, enlace) {
    const caja = estado || $('#tbGuardado');
    caja.hidden = false;
    caja.classList.toggle('mal', !!mal);
    caja.textContent = texto;
    if (enlace) {
      const a = document.createElement('a');
      a.href = enlace.url; a.textContent = enlace.texto;
      caja.append(' ', a);
    }
    if (estado && estado.getBoundingClientRect().top < 0) estado.scrollIntoView({ block: 'center' });
  }

  if ($('#inspiracion')) galeria();
  if ($('#tablero')) tablero();

  /* =========================================================== galería */
  function galeria() {
    const raiz = $('#inspiracion'), grid = $('#inGrid'), filtros = $('#inFiltros'), mas = $('#inMas'), barra = $('#inBarra');
    let pagina = 1, turno = 0;
    const elegidas = new Set();

    /* filtros */
    function parametros() {
      const p = new URLSearchParams();
      new FormData(filtros).forEach((v, k) => { if (String(v).trim()) p.set(k, String(v).trim()); });
      return p;
    }
    function hayFiltros() { $('#inLimpiar').hidden = ![...parametros()].length; }
    async function cargar(siguiente) {
      const t = ++turno, p = parametros();
      hayFiltros();
      if (!siguiente) { pagina = 1; history.replaceState(null, '', C.base + ([...p].length ? '?' + p : '')); }
      p.set('parcial', '1'); p.set('p', siguiente ? pagina + 1 : 1);
      grid.classList.toggle('cargando', !siguiente);
      mas.disabled = true;
      try {
        const d = await pedir('?' + p);
        if (t !== turno) return;
        if (siguiente) { grid.insertAdjacentHTML('beforeend', d.html); pagina++; } else grid.innerHTML = d.html;
        $$('.in-img', grid).forEach(marcar);
        $('#inCuenta').textContent = d.total;
        $('#inVacio').hidden = d.total > 0;
        if (!d.total) $('#inVacio').textContent = [...parametros()].length ? 'Nada con esos filtros.' : 'Todavía no hay imágenes.';
        mas.hidden = !d.hayMas;
      } catch (e) { if (t === turno) avisar(e.message, true); }
      if (t === turno) { grid.classList.remove('cargando'); mas.disabled = false; }
    }
    let reloj;
    filtros.addEventListener('submit', e => { e.preventDefault(); clearTimeout(reloj); cargar(); });
    filtros.addEventListener('input', e => {
      if (e.target.name === 'color' && e.target.checked) $$('[name=color]', filtros).forEach(c => { if (c !== e.target) c.checked = false; });
      clearTimeout(reloj);
      reloj = setTimeout(cargar, /^(q|tag)$/.test(e.target.name) ? 300 : 0);
    });
    $('#inLimpiar').addEventListener('click', () => {
      filtros.q.value = filtros.tag.value = '';
      $$('[type=checkbox]', filtros).forEach(c => { c.checked = false; });
      $('[name=cat][value=""]', filtros).checked = true;
      cargar();
    });
    mas.addEventListener('click', () => cargar(true));
    hayFiltros();

    /* selección */
    let ultima = null;
    function marcar(fig) {
      const si = elegidas.has(+fig.dataset.id);
      fig.classList.toggle('elegida', si);
      $('.in-sel', fig).setAttribute('aria-pressed', si);
    }
    function pintarBarra() {
      barra.hidden = !elegidas.size;
      grid.classList.toggle('in-eligiendo', elegidas.size > 0);
      $('#inN').textContent = elegidas.size === 1 ? '1 elegida' : elegidas.size + ' elegidas';
      borrarSel.innerHTML = '<i class="bi bi-trash"></i>'; borrarSel.dataset.ok = '';
    }
    function alternar(fig, rango) {
      const id = +fig.dataset.id, si = !elegidas.has(id), figs = $$('.in-img', grid);
      const a = figs.indexOf(fig), b = rango && ultima ? figs.indexOf(ultima) : a;
      figs.slice(Math.min(a, b < 0 ? a : b), Math.max(a, b) + 1).forEach(f => { elegidas[si ? 'add' : 'delete'](+f.dataset.id); marcar(f); });
      ultima = fig;
      pintarBarra();
    }
    function soltar() { elegidas.clear(); $$('.in-img', grid).forEach(marcar); pintarBarra(); }
    const borrarSel = $('#inBorrarSel');
    grid.addEventListener('click', e => {
      const fig = e.target.closest('.in-img');
      if (!fig || e.ctrlKey || e.metaKey) return;
      e.preventDefault();
      if (e.target.closest('.in-sel') || elegidas.size) alternar(fig, e.shiftKey); else abrir(+fig.dataset.id);
    });
    $('#inSoltar').addEventListener('click', soltar);
    $('[data-llevar]', barra).addEventListener('click', () => llevar([...elegidas], soltar));
    borrarSel.addEventListener('click', async () => {
      if (!borrarSel.dataset.ok) { borrarSel.dataset.ok = 1; borrarSel.textContent = '¿Borrar ' + elegidas.size + '?'; return; }
      try { await pedir('/borrar', { ids: [...elegidas] }); soltar(); cargar(); } catch (e) { avisar(e.message, true); }
    });

    /* ficha */
    const ficha = $('#inFicha'), form = $('form', ficha);
    let actual = null, antes = '';
    const foto = () => JSON.stringify(leer());
    function leer() {
      return {
        titulo: form.titulo.value, descripcion: form.descripcion.value, nota: form.nota.value,
        categorias: $$('[name=categorias]:checked', form).map(c => +c.value),
        etiquetas: form.etiquetas.value.split(',').map(s => s.trim()).filter(Boolean),
      };
    }
    function pintar(d) {
      actual = d;
      const img = $('.in-ficha-img img', ficha);
      if (img.dataset.src !== d.src) { img.dataset.src = d.src; img.src = d.src; img.alt = d.titulo; }
      $('.in-ficha-img a', ficha).href = d.src;
      $('[data-bajar]', ficha).href = d.src;
      $('[data-bajar]', ficha).download = (d.titulo || 'inspiracion-' + d.id).replace(/[\\/:*?"<>|]+/g, ' ') + d.src.match(/\.\w+$/)[0];
      ['titulo', 'descripcion', 'nota'].forEach(k => { form[k].value = d[k]; });
      form.titulo.placeholder = d.pendiente ? 'Todavía sin clasificar' : '';
      form.etiquetas.value = d.etiquetas.join(', ');
      $$('[name=categorias]', form).forEach(c => { c.checked = d.categorias.includes(+c.value); });
      $('.in-ia', form).hidden = !d.ia;
      const fav = $('[data-fav]', ficha);
      fav.classList.toggle('on', d.favorita);
      fav.firstElementChild.className = 'bi ' + (d.favorita ? 'bi-star-fill' : 'bi-star');
      const pie = $('.in-pie', ficha);
      pie.textContent = d.ancho + ' × ' + d.alto + ' · ' + d.fecha;
      const enlace = (url, t) => { const a = document.createElement('a'); a.href = url; a.textContent = t; return a; };
      if (d.fuente) { const a = enlace(d.fuente, new URL(d.fuente).hostname.replace(/^www\./, '')); a.target = '_blank'; a.rel = 'noopener'; pie.append(' · Fuente: ', a); }
      d.tableros.forEach((t, i) => pie.append(i ? ', ' : ' · En: ', enlace(C.base + '/tableros/' + t.id, t.nombre)));
      $('[data-quitar]', ficha).dataset.ok = '';
      $('[data-quitar]', ficha).innerHTML = '<i class="bi bi-trash"></i>';
      const fig = $('.in-img[data-id="' + d.id + '"]', grid);
      if (fig) {
        const t = d.titulo || 'Sin clasificar';
        $('figcaption', fig).textContent = t; $('a', fig).title = t; $('.in-fav', fig).hidden = !d.favorita;
      }
      ficha.classList.remove('ocupada');
      antes = foto();
    }
    async function trabajar(promesa) {
      ficha.classList.add('ocupada');
      try { pintar(await promesa); return true; } catch (e) { ficha.classList.remove('ocupada'); $('.in-pie', ficha).textContent = e.message; return false; }
    }
    /* Lo escrito no se pierde al pasar de imagen o cerrar */
    async function guardarSiHaceFalta() {
      if (actual && foto() !== antes) return trabajar(pedir('/' + actual.id + '/guardar', { ...leer(), auto: true }));
      return true;
    }
    async function abrir(id) {
      try {
        const d = await pedir('/' + id + '/datos');
        pintar(d);
        if (!ficha.open) ficha.showModal();
        $('.in-ficha-txt', ficha).scrollTop = 0;
      } catch (e) { avisar(e.message, true); }
    }
    async function paso(n) {
      const figs = $$('.in-img', grid), i = figs.findIndex(f => +f.dataset.id === actual.id), s = figs[i + n];
      if (s && await guardarSiHaceFalta()) abrir(+s.dataset.id);
    }
    $$('[data-paso]', ficha).forEach(b => b.addEventListener('click', () => paso(+b.dataset.paso)));
    ficha.addEventListener('keydown', e => {
      if (/^(INPUT|TEXTAREA)$/.test(e.target.tagName) && e.target.type !== 'checkbox') return;
      if (e.key === 'ArrowLeft') paso(-1);
      if (e.key === 'ArrowRight') paso(1);
    });
    ficha.addEventListener('close', () => { guardarSiHaceFalta().then(ok => { if (!ok) avisar('No se han guardado los cambios de «' + (actual.titulo || 'la imagen') + '».', true); }); });
    form.addEventListener('submit', async e => { e.preventDefault(); if (await trabajar(pedir('/' + actual.id + '/guardar', leer()))) ficha.close(); });
    $('[data-fav]', ficha).addEventListener('click', async () => { if (await guardarSiHaceFalta()) trabajar(pedir('/' + actual.id + '/favorita', {})); });
    $('[data-ia]', ficha).addEventListener('click', () => trabajar(pedir('/' + actual.id + '/reclasificar', { nota: form.nota.value })));
    $('[data-llevar1]', ficha).addEventListener('click', () => { const id = actual.id; ficha.close(); llevar([id]); });
    $('[data-quitar]', ficha).addEventListener('click', async e => {
      const b = e.currentTarget;
      if (!b.dataset.ok) { b.dataset.ok = 1; b.textContent = '¿Sí?'; return; }
      try {
        await pedir('/borrar', { ids: [actual.id] });
        elegidas.delete(actual.id); pintarBarra();
        actual = null; ficha.close(); cargar();
      } catch (err) { $('.in-pie', ficha).textContent = err.message; }
    });

    /* subir: botón, arrastrar, pegar */
    const fichero = $('#inFichero');
    async function subir(lista) {
      const fs = [...lista].filter(f => f.type.startsWith('image/') || /\.(heic|heif)$/i.test(f.name));
      if (!fs.length) return;
      let nuevas = 0, dup = 0; const mal = [];
      for (let i = 0; i < fs.length; i++) {
        avisar('Subiendo ' + (i + 1) + ' de ' + fs.length + '…');
        const fd = new FormData();
        fd.append('imagenes[]', fs[i], fs[i].name || 'pegada.png');
        try { const r = await pedir('/subir', fd); nuevas += r.nuevas; dup += r.duplicadas; mal.push(...r.errores); } catch (e) { mal.push(fs[i].name + ': ' + e.message); }
      }
      await cargar();
      const resumen = [nuevas && nuevas + (nuevas === 1 ? ' nueva' : ' nuevas'), dup && dup + ' ya ' + (dup === 1 ? 'estaba' : 'estaban'), ...mal].filter(Boolean).join(' · ');
      avisar(resumen, mal.length > 0);
      if (nuevas) preparar(resumen);
    }
    $('#inSubir').addEventListener('click', () => fichero.click());
    fichero.addEventListener('change', () => { subir(fichero.files); fichero.value = ''; });
    const conFicheros = e => e.dataTransfer && [...e.dataTransfer.types].includes('Files');
    let dentro = 0;
    document.addEventListener('dragenter', e => { if (conFicheros(e)) { dentro++; raiz.classList.add('soltando'); } });
    document.addEventListener('dragleave', e => { if (conFicheros(e) && --dentro <= 0) { dentro = 0; raiz.classList.remove('soltando'); } });
    document.addEventListener('dragover', e => { if (conFicheros(e)) e.preventDefault(); });
    document.addEventListener('drop', e => { if (!conFicheros(e)) return; e.preventDefault(); dentro = 0; raiz.classList.remove('soltando'); subir(e.dataTransfer.files); });
    document.addEventListener('paste', e => { const fs = e.clipboardData && e.clipboardData.files; if (fs && fs.length && !ficha.open) { e.preventDefault(); subir(fs); } });

    /* clasificar lo pendiente, paso a paso */
    let preparando = false;
    async function preparar(antesTexto) {
      if (preparando) return;
      preparando = true;
      const pre = antesTexto ? antesTexto + ' · ' : '';
      let hechas = 0;
      try {
        for (;;) {
          const r = await pedir('/preparar', {});
          hechas += r.hechas;
          if (r.error) { avisar(pre + r.error + ' Quedan ' + r.quedan + ' sin clasificar.', true); break; }
          if (!r.quedan || !r.hechas) { avisar(pre + (hechas === 1 ? '1 imagen clasificada.' : hechas + ' imágenes clasificadas.')); break; }
          avisar(pre + 'La IA está clasificando… quedan ' + r.quedan + '.');
        }
      } catch (e) { avisar(e.message, true); }
      preparando = false;
      if (hechas && !elegidas.size) cargar();
    }
    if (C.pendientes) { avisar('La IA está clasificando ' + C.pendientes + (C.pendientes === 1 ? ' imagen…' : ' imágenes…')); preparar(); }

    /* recuperar de Telegram */
    $('#inRecuperar').addEventListener('click', async e => {
      const b = e.currentTarget;
      b.disabled = true;
      let desde = 0, ok = 0, mal = 0;
      try {
        for (;;) {
          avisar('Buscando imágenes que ya le mandaste al bot… ' + (ok ? ok + ' recuperadas' : ''));
          const fd = new FormData(); fd.append('desde', desde);
          const r = await pedir('/recuperar', fd);
          ok += r.guardadas; mal += r.fallidas; desde = r.desde;
          if (!r.sigue) break;
        }
        const t = (ok ? ok + (ok === 1 ? ' recuperada' : ' recuperadas') : 'No hay ninguna nueva que recuperar') + (mal ? ' · ' + mal + ' no se han podido descargar' : '');
        avisar(t, mal > 0);
        if (ok) { await cargar(); preparar(t); }
      } catch (err) { avisar(err.message, true); }
      b.disabled = false;
    });

    if (C.abrir) abrir(C.abrir);
  }

  /* =========================================================== tablero */
  function tablero() {
    const lienzo = $('#tbLienzo'), ruta = '/tableros/' + C.tablero, mover = $('#tbMover'), HUECO = 12;
    const piezas = () => $$('.in-pieza', lienzo);
    const v = (p, k) => +p.dataset[k];
    const altoDe = p => v(p, 'w') / v(p, 'r');
    const escala = () => lienzo.clientWidth / 1000;

    function pintar() {
      const e = escala();
      let fondo = 0;
      piezas().forEach(p => {
        Object.assign(p.style, { left: v(p, 'x') * e + 'px', top: v(p, 'y') * e + 'px', width: v(p, 'w') * e + 'px', height: altoDe(p) * e + 'px', zIndex: v(p, 'z') });
        fondo = Math.max(fondo, v(p, 'y') + altoDe(p));
      });
      /* hueco debajo para poder bajar imágenes */
      lienzo.style.height = piezas().length ? (fondo + 160) * e + 'px' : '';
    }
    async function guardar(ps) {
      const g = $('#tbGuardado');
      g.textContent = 'Guardando…';
      try {
        await pedir(ruta + '/guardar', { piezas: ps.map(p => ({ id: v(p, 'id'), x: v(p, 'x'), y: v(p, 'y'), w: v(p, 'w'), z: v(p, 'z') })) });
        g.textContent = 'Guardado';
      } catch (e) { g.textContent = 'Sin guardar: ' + e.message; }
    }
    const editar = si => { lienzo.classList.toggle('in-moviendo', si); mover.setAttribute('aria-pressed', si); };
    editar(!matchMedia('(pointer: coarse)').matches);
    mover.addEventListener('click', () => editar(!lienzo.classList.contains('in-moviendo')));

    lienzo.addEventListener('pointerdown', ev => {
      const p = ev.target.closest('.in-pieza');
      if (!p || ev.button || !lienzo.classList.contains('in-moviendo') || ev.target.closest('.in-pz-quitar, .in-pz-ver')) return;
      ev.preventDefault();
      p.focus({ preventScroll: true });
      const tam = ev.target.classList.contains('in-pz-asa'), e = escala();
      const o = { x: v(p, 'x'), y: v(p, 'y'), w: v(p, 'w'), px: ev.pageX, py: ev.pageY };
      let movido = false;
      p.setPointerCapture(ev.pointerId);
      const mueve = m => {
        const dx = (m.pageX - o.px) / e, dy = (m.pageY - o.py) / e;
        if (!movido && Math.hypot(dx * e, dy * e) < 3) return;
        if (!movido) { movido = true; p.classList.add('arrastrando'); p.dataset.z = Math.max(...piezas().map(q => v(q, 'z'))) + 1; }
        if (tam) p.dataset.w = Math.round(Math.max(60, Math.min(1000 - o.x, o.w + Math.max(dx, dy * v(p, 'r')))));
        else {
          p.dataset.x = Math.round(Math.max(0, Math.min(1000 - o.w, o.x + dx)));
          p.dataset.y = Math.round(Math.max(0, o.y + dy));
        }
        pintar();
      };
      const fin = () => {
        p.removeEventListener('pointermove', mueve);
        p.removeEventListener('pointerup', fin);
        p.removeEventListener('pointercancel', fin);
        p.classList.remove('arrastrando');
        if (movido) guardar([p]);
      };
      p.addEventListener('pointermove', mueve);
      p.addEventListener('pointerup', fin);
      p.addEventListener('pointercancel', fin);
    });

    /* teclado: flechas mueven, + y − cambian el tamaño */
    let relojTecla;
    lienzo.addEventListener('keydown', e => {
      const p = e.target;
      if (!p.classList.contains('in-pieza') || !lienzo.classList.contains('in-moviendo')) return;
      const d = { ArrowLeft: ['x', -10], ArrowRight: ['x', 10], ArrowUp: ['y', -10], ArrowDown: ['y', 10], '+': ['w', 20], '-': ['w', -20] }[e.key];
      if (!d) return;
      e.preventDefault();
      const tope = d[0] === 'x' ? 1000 - v(p, 'w') : d[0] === 'w' ? 1000 - v(p, 'x') : 1e5;
      p.dataset[d[0]] = Math.max(d[0] === 'w' ? 60 : 0, Math.min(tope, v(p, d[0]) + d[1]));
      pintar();
      clearTimeout(relojTecla);
      relojTecla = setTimeout(() => guardar([p]), 500);
    });

    lienzo.addEventListener('click', async e => {
      const b = e.target.closest('.in-pz-quitar');
      if (!b) return;
      const p = b.closest('.in-pieza');
      try { await pedir(ruta + '/quitar', { ids: [v(p, 'id')] }); p.remove(); pintar(); } catch (err) { avisar(err.message, true); }
    });

    $('#tbOrdenar').addEventListener('click', () => {
      const ps = piezas().sort((a, b) => v(a, 'y') - v(b, 'y') || v(a, 'x') - v(b, 'x'));
      if (!ps.length) return;
      const n = ps.length < 3 ? ps.length : ps.length > 12 ? 4 : 3, w = Math.floor((1000 - HUECO * (n + 1)) / n), cols = Array(n).fill(HUECO);
      ps.forEach(p => {
        const c = cols.indexOf(Math.min(...cols));
        Object.assign(p.dataset, { x: HUECO + c * (w + HUECO), y: Math.round(cols[c]), w });
        cols[c] += altoDe(p) + HUECO;
      });
      pintar();
      guardar(ps);
    });
    $('#tbLlevar').addEventListener('click', () => { const ids = piezas().map(p => v(p, 'id')); if (ids.length) llevar(ids); });
    $('#tbNombre').addEventListener('click', () => $('#tbDNombre').showModal());
    $('#tbBorrar').addEventListener('click', () => $('#tbDBorrar').showModal());
    $('#tbDNombre form').addEventListener('submit', async e => {
      e.preventDefault();
      try { await pedir(ruta + '/guardar', { nombre: e.target.nombre.value }); location.reload(); } catch (err) { avisar(err.message, true); }
    });

    new ResizeObserver(() => pintar()).observe(lienzo.parentNode);
    pintar();
  }
})();
