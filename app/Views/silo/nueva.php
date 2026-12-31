<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?= $this->include('silo/_estilos_control') ?>
<?php
/**
 * Preparar una sesión: preguntas de una en una. Sin JS salen todas
 * seguidas y funciona igual. El nombre de verdad lo monta
 * SiloIdService::montar(); aquí solo se va enseñando.
 */
$v       = static fn (string $c): string => esc((string) ($datos[$c] ?? ''), 'attr');
$fallo   = static fn (string $c): string => isset($errores[$c]) ? '<div class="text-danger small mt-2">' . esc($errores[$c]) . '</div>' : '';
$tipoF   = $datos['fecha_tipo'] ?? 'dia';
$fechas  = ['dia' => 'Sé el día', 'mes' => 'Solo el mes', 'anio' => 'Solo el año', 'nada' => 'No lo sé'];
$contenido = $datos['contenido'] ?? [];
$accion  = $reserva ? 'silo/nueva/' . $id . '/corregir' : 'silo/nueva';
$chips   = static function (string $campo, array $lista, int $max): string {
    $h = '<div class="sn-chips">';
    foreach (array_slice($lista, 0, $max) as $n) {
        $h .= '<button type="button" class="sn-chip" data-campo="' . $campo . '" data-valor="' . esc($n, 'attr') . '">' . esc($n) . '</button>';
    }

    return $h . '</div>';
};
?>
<style>
    .sn { max-width: 40rem; }
    .sn fieldset { margin-bottom: 1.5rem; }
    .sn legend { font-size: 1.35rem; font-weight: 600; margin-bottom: .25rem; }
    .sn-nota { color: var(--bs-secondary-color); font-size: .9rem; margin-bottom: .9rem; }
    .sn-chips { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .75rem; }
    .sn-chip { border: 1px solid var(--bs-border-color); background: transparent; color: var(--bs-body-color); border-radius: 999px; padding: .35rem .85rem; font-size: .88rem; }
    .sn-chip:hover, .sn-chip.puesto { border-color: var(--silo-accent, #fbbf24); color: var(--bs-emphasis-color); }
    .sn-chip.puesto { background: rgba(251, 191, 36, .15); }
    .sn-nombre { font-family: var(--bs-font-monospace); font-size: .85rem; background: var(--bs-tertiary-bg); border-radius: .5rem; padding: .7rem .85rem; overflow-wrap: anywhere; margin-bottom: 1.25rem; }
    .sn-pie { display: flex; gap: .5rem; align-items: center; }
    .sn-cuenta { margin-left: auto; font-size: .85rem; color: var(--bs-secondary-color); }
</style>

<div class="silo-control-breadcrumb">
    <span class="silo-control-dot"></span>
    <a href="<?= site_url('silo') ?>">Silo</a> / <?= $reserva ? 'Corregir ' . esc($id) : 'Preparar una sesión' ?>
</div>
<h1 class="silo-control-titulo"><?= $reserva ? 'Corregir <strong>' . esc($id) . '</strong>' : 'Preparar una <strong>sesión</strong>' ?></h1>

<form class="sn" id="sn" method="post" action="<?= site_url($accion) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <?php if ($errores): ?><div class="alert alert-danger py-2">Falta algo por corregir.</div><?php endif; ?>

    <div class="small text-muted mb-1">La carpeta se llamará</div>
    <div class="sn-nombre" id="sn-nombre" aria-live="polite"><?= esc($id) ?> …</div>

    <fieldset data-paso <?= isset($errores['fecha']) ? 'data-fallo' : '' ?>>
        <legend>¿Cuándo fue?</legend>
        <p class="sn-nota">La fecha de la sesión, no la de hoy.</p>
        <div class="btn-group flex-wrap mb-3" role="group" aria-label="Qué sabes de la fecha">
            <?php foreach ($fechas as $k => $texto): ?>
                <input type="radio" class="btn-check" name="fecha_tipo" id="ft-<?= $k ?>" value="<?= $k ?>" <?= $tipoF === $k ? 'checked' : '' ?>>
                <label class="btn btn-outline-secondary" for="ft-<?= $k ?>"><?= $texto ?></label>
            <?php endforeach; ?>
        </div>
        <input class="form-control" type="date" name="fecha_dia" value="<?= $v('fecha_dia') ?>" aria-label="Día" data-fecha="dia">
        <input class="form-control" type="month" name="fecha_mes" value="<?= $v('fecha_mes') ?>" placeholder="2026-07" aria-label="Mes" data-fecha="mes">
        <input class="form-control" type="number" name="fecha_anio" value="<?= $v('fecha_anio') ?>" min="1900" max="<?= date('Y') ?>" placeholder="2019" aria-label="Año" data-fecha="anio">
        <?= $fallo('fecha') ?>
    </fieldset>

    <fieldset data-paso data-oblig="categoria" <?= isset($errores['categoria']) ? 'data-fallo' : '' ?>>
        <legend>¿De qué tipo es?</legend>
        <p class="sn-nota">Elige una de las que ya usas, o escribe otra.</p>
        <input class="form-control" name="categoria" value="<?= $v('categoria') ?>" aria-label="Categoría">
        <div class="small text-warning-emphasis mt-2" id="sn-cat-nueva" hidden>Esta categoría no existe todavía: se creará nueva.</div>
        <?= $chips('categoria', $usados['categoria'], 30) ?>
        <?= $fallo('categoria') ?>
    </fieldset>

    <fieldset data-paso data-oblig="tema" <?= isset($errores['tema']) ? 'data-fallo' : '' ?>>
        <legend>¿Qué es?</legend>
        <p class="sn-nota">Un nombre corto: «Sesión De Danza», «Cumpleaños De Marta».</p>
        <input class="form-control" name="tema" value="<?= $v('tema') ?>" list="sn-temas" aria-label="Tema">
        <datalist id="sn-temas"><?php foreach ($usados['tema'] as $n): ?><option value="<?= esc($n, 'attr') ?>"><?php endforeach; ?></datalist>
        <div class="mt-3">Lleva:</div>
        <?php foreach (['Fotos', 'Vídeos', 'Montajes'] as $i => $c): ?>
            <div class="form-check form-check-inline mt-1">
                <input class="form-check-input" type="checkbox" name="contenido[]" value="<?= $c ?>" id="sn-c<?= $i ?>" <?= in_array($c, $contenido, true) ? 'checked' : '' ?>>
                <label class="form-check-label" for="sn-c<?= $i ?>"><?= $c ?></label>
            </div>
        <?php endforeach; ?>
        <?= $fallo('tema') ?>
    </fieldset>

    <fieldset data-paso <?= isset($errores['lugar']) ? 'data-fallo' : '' ?>>
        <legend>¿Dónde?</legend>
        <p class="sn-nota">Opcional. Sin comas: «Arte Por Danza (Jerez)».</p>
        <input class="form-control" name="lugar" value="<?= $v('lugar') ?>" list="sn-lugares" aria-label="Lugar">
        <datalist id="sn-lugares"><?php foreach ($usados['lugar'] as $n): ?><option value="<?= esc($n, 'attr') ?>"><?php endforeach; ?></datalist>
        <?= $chips('lugar', $usados['lugar'], 12) ?>
        <?= $fallo('lugar') ?>
    </fieldset>

    <fieldset data-paso <?= isset($errores['personas']) ? 'data-fallo' : '' ?>>
        <legend>¿Quién sale?</legend>
        <p class="sn-nota">Opcional. Si son varias personas, sepáralas con comas.</p>
        <input class="form-control" name="personas" value="<?= $v('personas') ?>" aria-label="Personas">
        <?= $chips('personas', $usados['persona'], 16) ?>
        <?= $fallo('personas') ?>
    </fieldset>

    <fieldset data-paso>
        <legend>¿En qué carpeta está ahora?</legend>
        <p class="sn-nota">Opcional: si no la pones, te la pedirá el comando. En el Explorador: clic derecho en la carpeta → «Copiar como ruta de acceso».</p>
        <input class="form-control" name="origen" value="<?= $v('origen') ?>" placeholder="E:\Sesiones\Danza Lucia" aria-label="Carpeta de origen">
    </fieldset>

    <div class="sn-pie">
        <button type="button" class="btn btn-outline-secondary" id="sn-atras" hidden>Atrás</button>
        <button type="button" class="btn btn-warning" id="sn-sigue" hidden>Siguiente</button>
        <button type="submit" class="btn btn-warning" id="sn-fin"><?= $reserva ? 'Guardar' : 'Reservar este ID' ?></button>
        <span class="sn-cuenta" id="sn-cuenta"></span>
    </div>
</form>

<script>
(function () {
    const f = document.getElementById('sn'), $ = id => document.getElementById(id);
    const pasos = [...f.querySelectorAll('[data-paso]')];
    const categorias = <?= json_encode(array_map('mb_strtolower', $usados['categoria']), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    let n = Math.max(0, pasos.findIndex(p => 'fallo' in p.dataset));
    const val = c => f.elements[c].value.trim().replace(/\s+/g, ' ');
    const lista = s => s.split(',').map(x => x.trim()).filter(Boolean);

    function nombre() {
        const t = f.elements.fecha_tipo.value;
        f.querySelectorAll('[data-fecha]').forEach(i => { i.hidden = i.dataset.fecha !== t; });
        const fecha = t === 'nada' ? 'sinfecha' : val('fecha_' + t).replace(/-/g, '');
        const lleva = [...f.querySelectorAll('[name="contenido[]"]:checked')].map(c => c.value).join(' + ');
        const campos = [val('categoria'), val('tema') + (lleva ? ' (' + lleva + ')' : ''), val('lugar'), ...lista(val('personas'))];
        while (campos.length && !campos[campos.length - 1]) campos.pop();
        $('sn-nombre').textContent = [<?= json_encode($id) ?>, fecha || '¿fecha?', campos.join(', ') || '…'].join(' ');
        $('sn-cat-nueva').hidden = !val('categoria') || categorias.includes(val('categoria').toLowerCase());
        f.querySelectorAll('.sn-chip').forEach(b => {
            const c = b.dataset.campo, v = b.dataset.valor;
            const puesto = c === 'personas' ? lista(val(c)).includes(v) : val(c) === v;
            b.classList.toggle('puesto', puesto);
            b.setAttribute('aria-pressed', puesto);
        });
    }
    function completo(p) {
        const t = f.elements.fecha_tipo.value;
        const campo = p === pasos[0] ? (t === 'nada' ? null : f.elements['fecha_' + t]) : (p.dataset.oblig ? f.elements[p.dataset.oblig] : null);
        if (!campo) return true;
        campo.setCustomValidity(campo.value.trim() ? '' : 'Rellena esto para seguir.');
        return campo.reportValidity();
    }
    function pintar(foco) {
        pasos.forEach((p, i) => { p.hidden = i !== n; });
        $('sn-atras').hidden = n === 0;
        $('sn-sigue').hidden = n === pasos.length - 1;
        $('sn-fin').hidden = n !== pasos.length - 1;
        $('sn-cuenta').textContent = (n + 1) + ' de ' + pasos.length;
        if (foco) { const i = [...pasos[n].querySelectorAll('input:not([type=radio]):not([type=checkbox])')].find(x => !x.hidden); if (i) i.focus(); }
    }
    const seguir = () => { if (completo(pasos[n])) { n++; pintar(true); } };

    f.addEventListener('input', e => { e.target.setCustomValidity(''); nombre(); });
    f.addEventListener('click', e => {
        const b = e.target.closest('.sn-chip');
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
    $('sn-sigue').addEventListener('click', seguir);
    $('sn-atras').addEventListener('click', () => { n--; pintar(true); });
    f.addEventListener('submit', e => {
        const malo = pasos.findIndex(p => { const t = p.hidden; p.hidden = false; const ok = completo(p); p.hidden = t; return !ok; });
        if (malo >= 0) { e.preventDefault(); n = malo; pintar(true); completo(pasos[n]); return; }
        $('sn-fin').disabled = true;   // un doble clic reservaría dos ID
    });
    window.addEventListener('pageshow', () => { $('sn-fin').disabled = false; });
    nombre();
    pintar(false);
})();
</script>
<?= $this->endSection() ?>
