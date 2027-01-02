<?php
/**
 * Aviso «Preparando enlaces»: repite enlaces/preparar (leer webs + proponer
 * título, categorías y etiquetas + colocar en Descubre) mientras quede algo y
 * la página esté abierta. Arranca solo. Al acabar cada tanda lanza el evento
 * `enl-preparado` en document (detail = respuesta), por si la página quiere
 * refrescar algo.
 *
 * @var array{leer:int, proponer:int, total:int, colocar:int} $faltan
 */
$quedan = (int) ($faltan['total'] ?? 0) + (int) ($faltan['colocar'] ?? 0);
if ($quedan <= 0 || !\App\Services\EnlacesPropuestas::hayIA()) return;
?>
<section class="fv-panel en-preparar" id="enPreparar">
    <i class="bi bi-stars en-preparar-ico"></i>
    <div>
        <b>Preparando enlaces</b>
        <span class="t3" id="enPrepTxt">
            <?php if ($faltan['total']): ?><?= (int) $faltan['total'] ?> sin título: la IA les pone título, categoría y etiquetas, y ya se pueden usar en todas partes.<?php else: ?><?= (int) $faltan['colocar'] ?> por colocar en Descubre.<?php endif; ?>
            Deja la página abierta; si la cierras, sigue la próxima vez.
        </span>
    </div>
    <button type="button" class="fv-btn" id="enPrepBtn"><span>Pausar</span></button>
</section>
<script>
(() => {
    const btn = document.getElementById('enPrepBtn'), txt = document.getElementById('enPrepTxt'), caja = document.getElementById('enPreparar');
    let activo = true, fallos = 0, hechos = 0;
    const parar = t => { activo = false; btn.firstChild.textContent = 'Seguir'; caja.classList.remove('activo'); if (t) txt.textContent = t; };
    const paso = async () => {
        if (!activo) return;
        caja.classList.add('activo');
        let d;
        try {
            const r = await fetch('<?= site_url('enlaces/preparar') ?>', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            d = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(d.error || 'Fallo del servidor');
        } catch (e) {
            if (++fallos >= 3) { parar(`Se ha parado: ${e.message || 'sin conexión'}. Dale a «Seguir» para reintentar.`); return; }
            setTimeout(paso, 5000);
            return;
        }
        fallos = 0;
        hechos += d.propuestos;
        document.dispatchEvent(new CustomEvent('enl-preparado', { detail: d }));
        if (!activo) return;
        if (!d.quedan) { txt.textContent = hechos ? `Listo: ${hechos} enlaces con título propuesto. Ya están en el listado, el Repaso y Descubre.` : 'Listo: no queda nada por preparar.'; btn.hidden = true; caja.classList.remove('activo'); caja.classList.add('hecho'); return; }
        const f = d.faltan || {};
        if (!d.leidos && !d.propuestos && !d.colocados) {
            parar((d.descansan || []).length ? `${d.descansan.join(' y ')} nos bloquea ahora: quedan ${d.quedan} para dentro de media hora.` : `Esta vez no ha avanzado: quedan ${d.quedan}. Dale a «Seguir» para reintentar.`);
            return;
        }
        txt.textContent = `Hechos ${hechos} en esta visita · quedan ${f.total || 0} sin título`
            + (f.leer ? ` (${f.leer} por leer su web)` : '') + (f.colocar ? ` · ${f.colocar} por colocar en Descubre` : '') + '.';
        setTimeout(paso, 800);
    };
    btn.addEventListener('click', () => {
        if (activo) { parar('En pausa.'); return; }
        activo = true; fallos = 0; btn.firstChild.textContent = 'Pausar'; paso();
    });
    paso();
})();
</script>
