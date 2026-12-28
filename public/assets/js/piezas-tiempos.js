// Tiempo de una placa según su receta. Mismo cálculo que
// App\Services\PiezaReceta::calcular(), que es quien ajusta el modelo.
window.piezasTiempo = function (capas, receta, modelo, impresora) {
    function n(v) { v = parseFloat(String(v === null || v === undefined ? '' : v).replace(',', '.')); return isFinite(v) && v >= 0 ? v : null; }
    var exp = n(receta.exp_capa);
    var espera = (n(receta.espera_antes) || 0) + (n(receta.espera_subir) || 0) + (n(receta.espera_bajar) || 0);
    var g = modelo['e' + espera.toFixed(2)] || (espera > 0 ? modelo.con || modelo.sin : modelo.sin || modelo.con);
    if (!exp || !g) return null;
    var mov = (g.maquinas && g.maquinas[impresora]) || g.mov;
    var seg = exp + espera + mov;
    return {
        segCapa: seg, fijo: g.fijo, n: g.n, exp: exp, espera: espera, mov: mov,
        minutos: capas > 0 ? Math.round(capas * seg / 60 + g.fijo) : null
    };
};
