<?php
/**
 * Hogar — barra «¿Cuánto has tardado?»: un toque y listo, o se ignora.
 * Uso desde JS: hgTiempo(logId, nombre, alGuardar?, fija?)
 */
?>
<div class="fv hg-aviso" id="hgAviso" role="dialog" aria-label="Cuánto has tardado" hidden>
    <div class="hg-aviso-cab"><span id="hgAvisoTxt"></span><button type="button" class="fv-ibtn" data-cerrar title="Cerrar"><i class="bi bi-x-lg"></i></button></div>
    <div class="hg-chips">
        <?php foreach ([1, 3, 5, 10, 15, 20, 30, 45, 60] as $m): ?><button type="button" class="hg-chip" data-min="<?= $m ?>"><?= $m ?></button><?php endforeach; ?>
        <span class="hg-chips-u">min</span>
    </div>
</div>
<script>
(() => {
    const caja = document.getElementById('hgAviso');
    let log = null, cb = null, reloj = null;
    const cerrar = () => { caja.hidden = true; clearTimeout(reloj); };
    window.hgTiempo = (logId, nombre, alGuardar = null, fija = false) => {
        log = logId; cb = alGuardar;
        document.getElementById('hgAvisoTxt').textContent = nombre + ': ¿cuánto has tardado?';
        caja.hidden = false;
        clearTimeout(reloj);
        if (!fija) reloj = setTimeout(cerrar, 12000);
    };
    caja.addEventListener('click', async ev => {
        if (ev.target.closest('[data-cerrar]')) return cerrar();
        const b = ev.target.closest('[data-min]');
        if (!b) return;
        const mio = log, avisar = cb;
        clearTimeout(reloj);
        const r = await fetch('<?= site_url('hogar/tareas/logs') ?>/' + mio + '/tiempo', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
            body: new URLSearchParams({ minutos: b.dataset.min }),
        }).catch(() => null);
        if (!r || !r.ok) { document.getElementById('hgAvisoTxt').textContent = 'No se ha podido guardar. Prueba otra vez.'; return; }
        if (log === mio) cerrar();
        if (avisar) avisar();
    });
})();
</script>
