<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Preparar una sesión: preguntas de una en una. Sin JS salen todas
 * seguidas y funciona igual. El nombre de verdad lo monta
 * SiloIdService::montar(); aquí solo se va enseñando.
 */
$v       = static fn (string $c): string => esc((string) ($datos[$c] ?? ''), 'attr');
$fallo   = static fn (string $c): string => isset($errores[$c]) ? '<div class="sv-error" role="alert">' . esc($errores[$c]) . '</div>' : '';
$tipoF   = $datos['fecha_tipo'] ?? 'dia';
$fechas  = ['dia' => 'Sé el día', 'mes' => 'Solo el mes', 'anio' => 'Solo el año', 'nada' => 'No lo sé'];
$contenido = $datos['contenido'] ?? [];
$accion  = $reserva ? 'silo/nueva/' . $id . '/corregir' : 'silo/nueva';
$chips   = static function (string $campo, array $lista, int $max): string {
    $h = '<div class="sv-chips">';
    foreach (array_slice($lista, 0, $max) as $n) {
        $h .= '<button type="button" class="sv-chip" data-campo="' . $campo . '" data-valor="' . esc($n, 'attr') . '">' . esc($n) . '</button>';
    }

    return $h . '</div>';
};
?>

<form class="fv sv" id="sn" method="post" action="<?= site_url($accion) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="sv-cab">
        <div class="fv-top">
            <?= silo_migas($reserva ? ['silo/ids' => 'ID sin carpeta', 'silo/nueva/' . $id => $id, 'Corregir'] : ['Nueva sesión']) ?>
            <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('silo/ayuda/sesion') ?>"><i class="bi bi-question-circle"></i>Ayuda</a></div>
        </div>
        <h1><?= $reserva ? 'Corregir sesión' : 'Nueva sesión' ?></h1>
    </div>

    <div class="sv-cuerpo">
    <div class="sv-campos">
    <fieldset data-paso="calendar-event" <?= isset($errores['fecha']) ? 'data-fallo' : '' ?>>
        <legend><i class="bi bi-calendar-event" aria-hidden="true"></i>¿Cuándo fue?</legend>
        <p class="sv-nota">La fecha de la sesión, no la de hoy.</p>
        <div class="sv-chips antes" role="group" aria-label="Qué sabes de la fecha">
            <?php foreach ($fechas as $k => $texto): ?>
                <input type="radio" class="btn-check" name="fecha_tipo" id="ft-<?= $k ?>" value="<?= $k ?>" <?= $tipoF === $k ? 'checked' : '' ?>>
                <label class="sv-chip" for="ft-<?= $k ?>"><?= $texto ?></label>
            <?php endforeach; ?>
        </div>
        <input class="fv-input" type="date" name="fecha_dia" value="<?= $v('fecha_dia') ?>" aria-label="Día" data-fecha="dia">
        <input class="fv-input" type="month" name="fecha_mes" value="<?= $v('fecha_mes') ?>" placeholder="2026-07" aria-label="Mes" data-fecha="mes">
        <input class="fv-input" type="number" name="fecha_anio" value="<?= $v('fecha_anio') ?>" min="1900" max="<?= date('Y') ?>" placeholder="2019" aria-label="Año" data-fecha="anio">
        <?= $fallo('fecha') ?>
    </fieldset>

    <fieldset data-paso="folder2" data-oblig="categoria" <?= isset($errores['categoria']) ? 'data-fallo' : '' ?>>
        <legend><i class="bi bi-folder2" aria-hidden="true"></i>¿De qué tipo es?</legend>
        <p class="sv-nota">Elige una de las que ya usas, o escribe otra.</p>
        <input class="fv-input" name="categoria" value="<?= $v('categoria') ?>" aria-label="Categoría">
        <div class="sv-aviso" id="sn-cat-nueva" hidden>Esta categoría no existe todavía: se creará nueva.</div>
        <?= $chips('categoria', $usados['categoria'], 30) ?>
        <?= $fallo('categoria') ?>
    </fieldset>

    <fieldset data-paso="camera" data-oblig="tema" <?= isset($errores['tema']) ? 'data-fallo' : '' ?>>
        <legend><i class="bi bi-camera" aria-hidden="true"></i>¿Qué es?</legend>
        <p class="sv-nota">Un nombre corto: «Sesión De Danza», «Cumpleaños De Marta». Marca también qué lleva.</p>
        <input class="fv-input" name="tema" value="<?= $v('tema') ?>" list="sn-temas" aria-label="Tema">
        <datalist id="sn-temas"><?php foreach ($usados['tema'] as $n): ?><option value="<?= esc($n, 'attr') ?>"><?php endforeach; ?></datalist>
        <div class="sv-chips" role="group" aria-label="Qué lleva">
            <?php foreach ([['Fotos', 'fotos', 'image'], ['Vídeos', 'videos', 'camera-video'], ['Montajes', 'montajes', 'film']] as $i => [$c, $tipo, $icono]): ?>
                <input class="btn-check" type="checkbox" name="contenido[]" value="<?= $c ?>" id="sn-c<?= $i ?>" <?= in_array($c, $contenido, true) ? 'checked' : '' ?>>
                <label class="sv-chip tc-<?= $tipo ?>" for="sn-c<?= $i ?>"><i class="bi bi-<?= $icono ?>" aria-hidden="true"></i><?= $c ?></label>
            <?php endforeach; ?>
        </div>
        <?= $fallo('tema') ?>
    </fieldset>

    <fieldset data-paso="geo-alt" <?= isset($errores['lugar']) ? 'data-fallo' : '' ?>>
        <legend><i class="bi bi-geo-alt" aria-hidden="true"></i>¿Dónde? <small>Opcional</small></legend>
        <p class="sv-nota">Sin comas: «Arte Por Danza (Jerez)».</p>
        <input class="fv-input" name="lugar" value="<?= $v('lugar') ?>" list="sn-lugares" aria-label="Lugar">
        <datalist id="sn-lugares"><?php foreach ($usados['lugar'] as $n): ?><option value="<?= esc($n, 'attr') ?>"><?php endforeach; ?></datalist>
        <?= $chips('lugar', $usados['lugar'], 8) ?>
        <?= $fallo('lugar') ?>
    </fieldset>

    <fieldset data-paso="people" <?= isset($errores['personas']) ? 'data-fallo' : '' ?>>
        <legend><i class="bi bi-people" aria-hidden="true"></i>¿Quién sale? <small>Opcional</small></legend>
        <p class="sv-nota">Si son varias personas, sepáralas con comas.</p>
        <input class="fv-input" name="personas" value="<?= $v('personas') ?>" aria-label="Personas">
        <?= $chips('personas', $usados['persona'], 10) ?>
        <?= $fallo('personas') ?>
    </fieldset>

    <fieldset data-paso="hdd">
        <legend><i class="bi bi-hdd" aria-hidden="true"></i>¿En qué carpeta está ahora? <small>Opcional</small></legend>
        <p class="sv-nota">Si no la pones, te la pedirá el comando. En el Explorador: clic derecho en la carpeta → «Copiar como ruta de acceso».</p>
        <input class="fv-input" name="origen" value="<?= $v('origen') ?>" placeholder="E:\Sesiones\Danza Lucia" aria-label="Carpeta de origen">
    </fieldset>

    </div>

    <?php $apartados = [['Cuándo', 'calendar-event'], ['Tipo', 'folder2'], ['Qué es', 'camera'], ['Dónde', 'geo-alt'], ['Quién', 'people'], ['Carpeta', 'hdd']]; ?>
    <div class="sv-lado sv-ficha" id="sn-lado">
        <div class="sv-ahorcado" id="sn-nombre" role="group" aria-label="Así se llamará la carpeta">
            <span class="sv-hueco lleno fijo"><span class="sv-letras"><?php foreach (str_split($id) as $c): ?><i><?= esc($c) ?></i><?php endforeach; ?></span><small><?= $reserva ? 'ID' : 'ID nuevo' ?></small></span>
            <?php foreach (array_slice($apartados, 0, 5) as $i => [$t]): ?>
                <?php if ($i > 1): ?><span class="sv-coma" aria-hidden="true">,</span><?php endif; ?>
                <button type="button" class="sv-hueco" data-ir="<?= $i ?>" data-nombre="<?= $t ?>"><span class="sv-letras" aria-hidden="true"></span><small><?= $t ?></small></button>
            <?php endforeach; ?>
        </div>
        <nav class="sv-tira" id="sn-tira" aria-label="Pasos" hidden>
            <?php foreach ($apartados as $i => [$t, $icono]): ?>
                <button type="button" data-ir="<?= $i ?>"><i class="bi bi-<?= $icono ?>"></i><span><?= $t ?></span></button>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="sv-pie" id="sn-pie">
        <button type="button" class="fv-btn" id="sn-atras" hidden>Atrás</button>
        <button type="button" class="fv-btn fv-btn-pri" id="sn-sigue" hidden>Siguiente</button>
        <button type="submit" class="fv-btn fv-btn-pri" id="sn-fin"><?= $reserva ? 'Guardar' : 'Reservar este ID' ?></button>
    </div>
    </div>
</form>

<script>
(function () {
    const f = document.getElementById('sn'), $ = id => document.getElementById(id);
    const pasos = [...f.querySelectorAll('[data-paso]')];
    const categorias = <?= json_encode(array_map('mb_strtolower', $usados['categoria']), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    let n = Math.max(0, pasos.findIndex(p => 'fallo' in p.dataset));
    const ancho = matchMedia('(min-width: 992px)');
    const tira = [...$('sn-tira').children], huecos = [...f.querySelectorAll('button.sv-hueco')];
    const antes = huecos.map(() => '');
    const val = c => f.elements[c].value.trim().replace(/\s+/g, ' ');
    const lista = s => s.split(',').map(x => x.trim()).filter(Boolean);

    // Como en el ahorcado: una raya por letra. Cada palabra va junta para que
    // el nombre solo salte de línea entre palabras.
    function pintarHueco(b, letras, previas) {
        const caja = b.firstElementChild;
        if (letras === previas) return;
        let k = 0;
        caja.replaceChildren(...letras.split(' ').map(palabra => {
            const w = document.createElement('span');
            [...palabra].forEach(c => {
                const l = document.createElement('i');
                if (c !== '_') { l.textContent = c; if (previas[k] !== c) l.className = 'cae'; }
                w.append(l);
                k += c.length;
            });
            k++;
            return w;
        }));
    }
    function nombre() {
        const t = f.elements.fecha_tipo.value;
        f.querySelectorAll('[data-fecha]').forEach(i => { i.hidden = i.dataset.fecha !== t; });
        const fecha = t === 'nada' ? 'sinfecha' : val('fecha_' + t).replace(/-/g, '');
        const lleva = [...f.querySelectorAll('[name="contenido[]"]:checked')].map(c => c.value).join(' + ');
        const puesto = [fecha, val('categoria'), val('tema'), val('lugar'), lista(val('personas')).join(', ')];
        // Rayas de cada hueco: la fecha tiene las suyas justas; el resto, a ojo.
        const rayas = [{ dia: 8, mes: 6, anio: 4, nada: 8 }[t], 7, 11, 8, 7];
        huecos.forEach((b, i) => {
            const v = puesto[i], aqui = i === n;
            // Lo que falta se ve mientras está vacío o se está escribiendo.
            let letras = v + '_'.repeat(!v || aqui ? Math.max(0, rayas[i] - v.length) : 0);
            if (i === 2 && (lleva || !v || aqui)) letras += ' (' + (lleva || '_____') + ')';
            pintarHueco(b, letras, antes[i]);
            antes[i] = letras;
            b.classList.toggle('lleno', !!v);
            b.setAttribute('aria-label', b.dataset.nombre + ': ' + (v ? v + (i === 2 && lleva ? ' (' + lleva + ')' : '') : 'sin rellenar'));
        });
        [...puesto, val('origen')].forEach((v, i) => tira[i].classList.toggle('hecho', !!v));
        $('sn-cat-nueva').hidden = !val('categoria') || categorias.includes(val('categoria').toLowerCase());
        f.querySelectorAll('.sv-chip[data-campo]').forEach(b => {
            const c = b.dataset.campo, v = b.dataset.valor;
            const si = c === 'personas' ? lista(val(c)).includes(v) : val(c) === v;
            b.classList.toggle('puesto', si);
            b.setAttribute('aria-pressed', si);
        });
    }
    function completo(p) {
        const t = f.elements.fecha_tipo.value;
        const campo = p === pasos[0] ? (t === 'nada' ? null : f.elements['fecha_' + t]) : (p.dataset.oblig ? f.elements[p.dataset.oblig] : null);
        if (!campo) return true;
        campo.setCustomValidity(campo.value.trim() ? '' : 'Rellena esto para seguir.');
        return campo.reportValidity();
    }
    // En pantalla ancha se ve todo a la vez; en el móvil, un paso cada vez.
    function pintar(foco) {
        const todo = ancho.matches, ultimo = n === pasos.length - 1;
        pasos.forEach((p, i) => { p.hidden = !todo && i !== n; });
        todo ? $('sn-lado').append($('sn-pie')) : $('sn-lado').after($('sn-pie'));
        $('sn-atras').hidden = todo || n === 0;
        $('sn-sigue').hidden = todo || ultimo;
        $('sn-fin').hidden = !todo && !ultimo;
        marcar();
        if (foco) { const i = [...pasos[n].querySelectorAll('.fv-input')].find(x => !x.hidden) || pasos[n].querySelector(':checked'); if (i) i.focus(); }
    }
    function marcar() {
        nombre();
        [...tira, ...huecos].forEach(b => { +b.dataset.ir === n ? b.setAttribute('aria-current', 'step') : b.removeAttribute('aria-current'); });
    }
    const seguir = () => { if (completo(pasos[n])) { n++; pintar(true); } };

    // «Boda (Fotos + Vídeos)» escrito o pegado en el tema: el paréntesis pasa
    // a las casillas, para que no salga dos veces en el nombre.
    function sacarContenido(i) {
        const m = i.value.match(/^(.*?)\s*\(([^()]+)\)\s*$/);
        if (!m) return;
        const sin = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim().replace(/s$/, '');
        const cajas = [...f.querySelectorAll('[name="contenido[]"]')];
        const puestas = m[2].split(/[+,&]|\s+y\s+/i).map(t => cajas.find(c => sin(c.value) === sin(t)));
        if (!puestas.every(Boolean)) return;   // «(Jerez)» es parte del tema
        puestas.forEach(c => { c.checked = true; });
        i.value = m[1];
    }
    f.addEventListener('input', e => {
        if (e.target.name === 'tema') sacarContenido(e.target);
        e.target.setCustomValidity('');
        nombre();
    });
    f.addEventListener('click', e => {
        const b = e.target.closest('.sv-chip[data-campo]');
        if (!b) return;
        const i = f.elements[b.dataset.campo], v = b.dataset.valor;
        if (b.dataset.campo === 'personas') {
            const l = lista(i.value);
            i.value = (l.includes(v) ? l.filter(x => x !== v) : [...l, v]).join(', ');
        } else {
            i.value = i.value.trim() === v ? '' : v;
        }
        i.setCustomValidity('');
        nombre();
    });
    f.addEventListener('keydown', e => {
        if (e.key === 'Enter' && e.target.matches('input') && n < pasos.length - 1) { e.preventDefault(); seguir(); }
    });
    f.addEventListener('focusin', e => { const i = pasos.indexOf(e.target.closest('[data-paso]')); if (i >= 0 && i !== n) { n = i; marcar(); } });
    ancho.addEventListener('change', () => pintar(false));
    $('sn-tira').hidden = false;
    [...tira, ...huecos].forEach(b => b.addEventListener('click', () => {
        const i = +b.dataset.ir;
        if (ancho.matches) { n = i; pintar(true); return; }
        // Hacia delante solo si lo de en medio está relleno.
        while (n < i && completo(pasos[n])) { n++; pintar(false); }
        if (n > i) n = i;
        pintar(false);
    }));
    $('sn-sigue').addEventListener('click', seguir);
    $('sn-atras').addEventListener('click', () => { n--; pintar(true); });
    f.addEventListener('submit', e => {
        const malo = pasos.findIndex(p => { const t = p.hidden; p.hidden = false; const ok = completo(p); p.hidden = t; return !ok; });
        if (malo >= 0) { e.preventDefault(); n = malo; pintar(true); completo(pasos[n]); return; }
        $('sn-fin').disabled = true;   // un doble clic reservaría dos ID
    });
    window.addEventListener('pageshow', () => { $('sn-fin').disabled = false; });
    pintar(ancho.matches);
})();
</script>
<?= $this->endSection() ?>
