<?php
/**
 * «Rehacer títulos a ciegas»: los que la IA tituló sin poder leer la web y que
 * ahora sí se leen. Dice antes cuántas llamadas y cuánto cuesta; no arranca solo.
 *
 * @var array{titulos:int, fichas:int, llamadas:int, coste:float} $r
 */
if (empty($r['llamadas'])) return;
$n = (int) $r['titulos'];
$f = (int) $r['fichas'];
$coste = number_format(max(0.01, ceil($r['coste'] * 100) / 100), 2, ',', '');
?>
<section class="fv-panel en-preparar" id="enRehacer">
    <i class="bi bi-eyeglasses en-preparar-ico"></i>
    <div>
        <b><?= $n ? $n . ($n === 1 ? ' título puesto' : ' títulos puestos') . ' a ciegas' : $f . ($f === 1 ? ' ficha' : ' fichas') . ' de Descubre por rehacer' ?></b>
        <span class="t3" id="enRehTxt"><?= $n ? 'La IA no pudo leer la web y ahora sí se puede. Rehace título, categorías, etiquetas y ficha de Descubre.' : 'El título ya está rehecho; falta su ficha.' ?> <?= (int) $r['llamadas'] ?> <?= (int) $r['llamadas'] === 1 ? 'llamada' : 'llamadas' ?> a la IA, unos <?= $coste ?> $.</span>
    </div>
    <button type="button" class="fv-btn" id="enRehBtn">Rehacer</button>
</section>
<script>
(() => {
    const btn = document.getElementById('enRehBtn'), txt = document.getElementById('enRehTxt'), caja = document.getElementById('enRehacer');
    let activo = false, titulos = 0, fichas = 0;
    const parar = t => { activo = false; btn.disabled = false; btn.textContent = 'Seguir'; caja.classList.remove('activo'); txt.textContent = t; };
    const resumen = () => `${titulos} títulos y ${fichas} fichas repasados`;
    btn.addEventListener('click', async () => {
        if (activo) { activo = false; btn.disabled = true; txt.textContent = 'Parando al acabar esta tanda…'; return; }
        activo = true;
        btn.textContent = 'Parar';
        caja.classList.add('activo');
        txt.textContent = 'Rehaciendo…';
        while (activo) {
            let d;
            try {
                const r = await fetch('<?= site_url('enlaces/revision/rehacer') ?>', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                d = await r.json().catch(() => ({}));
                if (!r.ok) throw new Error(d.error || 'Fallo del servidor');
            } catch (e) { parar(`Se ha parado: ${e instanceof TypeError ? 'sin conexión' : e.message}. Lo hecho queda.`); return; }
            if (d.paso === 'titulos') titulos += d.hechos;
            if (d.paso === 'fichas') fichas += d.hechos;
            if (!d.hechos || !d.faltan.llamadas) {
                caja.classList.remove('activo');
                caja.classList.add('hecho');
                btn.hidden = true;
                txt.textContent = `Listo: ${resumen()}. Confírmalos en «Por filas».`;
                return;
            }
            if (activo) txt.textContent = `${resumen()} · quedan ${d.faltan.titulos} títulos y ${d.faltan.fichas} fichas.`;
        }
        parar(`En pausa: ${resumen()}.`);
    });
})();
</script>
