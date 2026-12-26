<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
/**
 * Hogar — Ahora: dices cuánto rato tienes y sale UNA tarea que cabe.
 * Con una en marcha, la pantalla es solo el cronómetro.
 *
 * @var array|null $enMarcha   tarea con habitacion, segundos_est
 * @var int        $llevas     segundos desde que empezó
 * @var array      $candidatas [['id','nombre','hab','icono','seg','medida','toca'], ...] ya ordenadas
 * @var array|null $hecha      registro recién terminado: id, nombre, segundos
 * @var array      $hoy        ['tareas' => n, 'segundos' => n]
 */
$sub = $hoy['tareas']
    ? '<span class="e-ok"><i class="bi bi-check2"></i> Hoy: ' . $hoy['tareas'] . ($hoy['tareas'] === 1 ? ' tarea' : ' tareas') . ($hoy['segundos'] ? ' · ' . hogar_duracion($hoy['segundos']) : '') . '</span>'
    : '<span>Solo una cosa. La primera que salga vale.</span>';
?>
<div class="fv rc estrecho">
    <?= view('hogar/_cabecera', ['activa' => 'ahora', 'titulo' => 'Ahora', 'sub' => $sub]) ?>

    <?php if ($hecha): ?>
        <div class="fv-flash fv-flash-ok">
            <i class="bi bi-check-circle"></i>
            <span><?= esc($hecha['nombre']) ?>, hecha<?= $hecha['segundos'] !== null ? ' en ' . hogar_duracion((int) $hecha['segundos']) : '' ?>.</span>
            <button type="button" class="hg-enlace" id="hgCorregir"><?= $hecha['segundos'] !== null ? 'Corregir tiempo' : 'Apuntar tiempo' ?></button>
        </div>
    <?php endif; ?>

    <?php if ($enMarcha): ?>
        <div class="fv-panel hg-foco">
            <span class="hg-foco-hab"><i class="bi bi-<?= esc($enMarcha['habitacion']['icono'] ?? 'house') ?>"></i><?= esc($enMarcha['habitacion']['nombre'] ?? '') ?></span>
            <h2><?= esc($enMarcha['nombre']) ?></h2>
            <div class="hg-reloj" id="hgReloj">0:00</div>
            <span class="hg-foco-est"><?= $enMarcha['segundos_est'] !== null ? 'Suele llevar ' . hogar_duracion($enMarcha['segundos_est']) : 'Primera vez que la mides' ?></span>
            <form method="post" action="<?= site_url('hogar/tareas/' . $enMarcha['id'] . '/terminar') ?>"><?= csrf_field() ?>
                <button type="submit" class="fv-btn fv-btn-pri hg-grande"><i class="bi bi-check-lg"></i>Hecho</button>
            </form>
            <form method="post" action="<?= site_url('hogar/tareas/' . $enMarcha['id'] . '/dejar') ?>"><?= csrf_field() ?>
                <button type="submit" class="hg-enlace">Dejarla para otro momento</button>
            </form>
        </div>
    <?php else: ?>
        <div class="rc-sec">
            <span class="rc-lbl" id="hgPregunta">¿Cuánto rato tienes?</span>
            <div class="hg-chips" id="hgRatos">
                <?php foreach ([5, 10, 15, 30, 60] as $m): ?><button type="button" class="hg-chip" data-min="<?= $m ?>"><?= $m === 60 ? '1 h' : $m . ' min' ?></button><?php endforeach; ?>
                <button type="button" class="hg-chip" data-min="0">Sin límite</button>
            </div>
        </div>

        <div class="fv-panel hg-foco" id="hgFoco" hidden>
            <span class="hg-foco-hab"><i id="hgIco"></i><span id="hgHab"></span></span>
            <h2 id="hgNombre"></h2>
            <span class="hg-foco-est" id="hgEst"></span>
            <form method="post" id="hgEmpezar"><?= csrf_field() ?>
                <button type="submit" class="fv-btn fv-btn-pri hg-grande"><i class="bi bi-play-fill"></i>Empezar</button>
            </form>
            <button type="button" class="hg-enlace" id="hgOtra">Otra</button>
        </div>
        <div class="fv-panel rc-vacio" id="hgNada" hidden></div>

        <details class="hg-caben" id="hgCaben" hidden>
            <summary id="hgCabenTxt"></summary>
            <div class="hg-tareas" id="hgCabenLista"></div>
        </details>
    <?php endif; ?>
</div>

<?= view('hogar/_tiempo') ?>
<script>
(() => {
    <?php if ($hecha): ?>
    document.getElementById('hgCorregir').addEventListener('click', () =>
        hgTiempo(<?= (int) $hecha['id'] ?>, <?= json_encode($hecha['nombre'], JSON_HEX_TAG | JSON_HEX_AMP) ?>, () => location.reload(), true));
    <?php endif; ?>

    <?php if ($enMarcha): ?>
    const inicio = Date.now() - <?= (int) $llevas ?> * 1000, reloj = document.getElementById('hgReloj');
    const pintarReloj = () => {
        const s = Math.max(0, Math.floor((Date.now() - inicio) / 1000)), h = Math.floor(s / 3600), m = Math.floor(s / 60) % 60;
        reloj.textContent = (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s % 60).padStart(2, '0');
    };
    pintarReloj();
    setInterval(pintarReloj, 1000);
    <?php else: ?>
    const todas = <?= json_encode($candidatas, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const $ = id => document.getElementById(id);
    // Se guarda la hora a la que se acaba el rato, no los minutos: al terminar
    // una tarea, lo siguiente que sale ya cabe en lo que queda.
    const CLAVE = 'hogar_rato';
    let rato = null, caben = [], i = 0;
    try { rato = JSON.parse(localStorage.getItem(CLAVE)); } catch (e) {}
    const caduca = r => r.min ? r.hasta : r.desde + 3 * 3600e3;
    if (rato && Date.now() - caduca(rato) > 3600e3) rato = null;

    const texto = s => s < 60 ? 'menos de 1 min' : (s < 3570 ? Math.round(s / 60) + ' min' : Math.floor(Math.round(s / 60) / 60) + ' h ' + (Math.round(s / 60) % 60 || '')).trim();
    const est = t => t.seg === null ? 'Sin medir: hoy sabrás cuánto lleva' : (t.medida ? 'Suele llevar ' : 'A ojo, ') + texto(t.seg);

    function pintarTarea() {
        const t = caben[i];
        $('hgIco').className = 'bi bi-' + t.icono;
        $('hgHab').textContent = t.hab;
        $('hgNombre').textContent = t.nombre;
        $('hgEst').textContent = est(t);
        $('hgEmpezar').action = '<?= site_url('hogar/tareas') ?>/' + t.id + '/empezar';
    }
    function pintar() {
        document.querySelectorAll('#hgRatos [data-min]').forEach(b => b.classList.toggle('on', !!rato && +b.dataset.min === rato.min));
        const quedan = !rato ? 0 : rato.min ? (rato.hasta - Date.now()) / 1000 : Infinity;
        const acabado = !!rato && quedan < 60;
        caben = rato && !acabado ? todas.filter(t => t.seg === null || t.seg <= quedan) : [];
        i = 0;
        $('hgPregunta').textContent = !rato || !rato.min ? '¿Cuánto rato tienes?' : acabado ? 'Se acabó el rato. ¿Tienes más?' : 'Te quedan ' + texto(quedan);
        $('hgFoco').hidden = !caben.length;
        $('hgNada').hidden = !rato || acabado || !!caben.length;
        $('hgNada').textContent = todas.length ? 'Nada cabe en ese rato. Prueba con uno más largo.' : 'No toca nada ahora mismo.';
        $('hgOtra').hidden = $('hgCaben').hidden = caben.length < 2;
        if (!caben.length) return;
        pintarTarea();
        $('hgCabenTxt').textContent = 'Ver las ' + caben.length + ' que puedes hacer';
        $('hgCabenLista').replaceChildren(...caben.map((t, n) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'hg-cabe';
            const a = document.createElement('span'), c = document.createElement('small');
            a.textContent = t.nombre + ' · ' + t.hab;
            c.textContent = t.seg === null ? 'sin medir' : texto(t.seg);
            b.append(a, c);
            b.onclick = () => { i = n; pintarTarea(); $('hgCaben').open = false; $('hgFoco').scrollIntoView({ block: 'center' }); };
            return b;
        }));
    }
    $('hgRatos').addEventListener('click', ev => {
        const b = ev.target.closest('[data-min]');
        if (!b) return;
        const min = +b.dataset.min;
        rato = { min, desde: Date.now(), hasta: Date.now() + min * 60e3 };
        localStorage.setItem(CLAVE, JSON.stringify(rato));
        pintar();
    });
    $('hgOtra').addEventListener('click', () => { i = (i + 1) % caben.length; pintarTarea(); });
    pintar();
    <?php endif; ?>
})();
</script>
<?= $this->endSection() ?>
