// Bloque «Con la receta de la resina» del modal de la calculadora. Escucha en
// el documento porque el modal puede llegar después de cargar la página.
(function () {
    if (window.pzCalcReceta) return;
    window.pzCalcReceta = true;

    function pintar() {
        var caja = document.getElementById('calcReceta'), sel = document.getElementById('calcResina');
        if (!caja || !sel || !window.piezasTiempo) return;
        var capas = parseInt(document.getElementById('calcCapas').value, 10) || 0;
        var receta = JSON.parse(sel.selectedOptions[0].dataset.receta), modelo = JSON.parse(caja.dataset.modelo);
        var fin = document.getElementById('calcFin').value;
        var es = function (n) { return n.toLocaleString('es-ES', { maximumFractionDigits: 1 }); };
        caja.querySelectorAll('[data-calc-maquina]').forEach(function (fila) {
            var t = window.piezasTiempo(capas, receta, modelo, fila.dataset.calcMaquina), inicio = '';
            fila.querySelector('[data-detalle]').textContent = t
                ? es(t.segCapa) + ' s/capa (' + es(t.exp) + ' luz + ' + es(t.espera) + ' espera + ' + es(t.mov) + ' mov.) + ' + es(t.fijo) + ' min' : 'sin datos';
            fila.querySelector('[data-total-receta]').textContent = t && t.minutos
                ? Math.floor(t.minutos / 60) + ' h ' + (t.minutos % 60) + ' min' : '—';
            if (fin && t && t.minutos) {
                var d = new Date();
                d.setHours(+fin.split(':')[0], +fin.split(':')[1], 0, 0);
                if (d <= new Date()) d.setDate(d.getDate() + 1);
                d = new Date(d.getTime() - t.minutos * 60000);
                inicio = 'Iniciar: ' + d.toLocaleString('es-ES', { weekday: 'short', hour: '2-digit', minute: '2-digit' }) + (d < new Date() ? ' · ya no llegas' : '');
            }
            fila.querySelector('[data-inicio-receta]').textContent = inicio;
        });
    }

    function siEsDelModal(e) { if (/^calc(Capas|Fin|Resina)$/.test(e.target.id || '')) pintar(); }
    document.addEventListener('input', siEsDelModal);
    document.addEventListener('change', siEsDelModal);
    document.addEventListener('shown.bs.modal', function (e) { if (e.target.id === 'modalCalcTiempo') pintar(); });
})();
