<?php
/** Gasto de la API de Claude: barritas junto al logo y, al pulsar, el detalle. Solo para admin. */
use App\Services\GastoIA;

if (! logged_in() || ! in_groups('admin')) {
    return;
}
// El menú C pinta cabecera de escritorio y de móvil: una sola consulta para las dos y un id distinto
// para cada detalle. La cuenta va en la clase: un `static` aquí se reinicia en cada include.
[$g, $vez] = GastoIA::paraCabecera();
if ($g === null) {
    return;
}
$id     = 'gastoIa' . $vez;
$meses  = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$fecha  = static fn (string $f) => (int) substr($f, 8, 2) . ' ' . $meses[(int) substr($f, 5, 2) - 1];
$dinero = static fn (float $v) => GastoIA::dinero($v);
$ultimo = count($g['dias']) - 1;
$barras = static function (array $dias) {
    $max = max(array_column($dias, 'coste')) ?: 1;

    return array_map(static fn ($d) => $d['coste'] > 0 ? max(8, round($d['coste'] / $max * 100)) : 0, $dias);
};
$altos     = $barras($g['dias']);
$usos      = array_slice($g['usos'], 0, 5, true);
$resto     = array_sum($g['usos']) - array_sum($usos);
if ($resto > 0) {
    $usos['Otros'] = $resto;
}
$maxUso    = $usos ? (max($usos) ?: 1) : 1;
$leeHoy    = 'Hoy · ' . $dinero($g['hoy']);
$ver       = (int) @filemtime(FCPATH . 'assets/css/gasto-ia.css');
?>
<?php if ($vez === 1): ?><link href="<?= base_url('assets/css/gasto-ia.css') ?>?v=<?= $ver ?>" rel="stylesheet"><?php endif; ?>
<button type="button" class="gia d-print-none" popovertarget="<?= $id ?>" aria-label="Gasto en la IA este mes: <?= $dinero($g['mes']) ?>. Ver detalle" title="Gasto en la IA este mes">
    <span class="gia-mini" aria-hidden="true"><?php foreach ($barras($mini = array_slice($g['dias'], -14)) as $i => $h): ?><i<?= $i === count($mini) - 1 ? ' class="hoy"' : '' ?> style="--h:<?= $h ?>%;--i:<?= $i ?>"></i><?php endforeach; ?></span>
    <span class="gia-n"><?= $dinero($g['mes']) ?></span>
</button>
<div class="gia-pop" id="<?= $id ?>" popover role="dialog" aria-label="Gasto en la IA">
    <div class="gia-cab">
        <div>
            <small>Claude este mes</small>
            <strong><?= $dinero($g['mes']) ?></strong>
        </div>
        <dl>
            <div><dt>Hoy</dt><dd><?= $dinero($g['hoy']) ?></dd></div>
            <?php if ($g['prevision'] !== null): ?><div><dt>A este ritmo</dt><dd><?= $dinero($g['prevision']) ?></dd></div><?php endif; ?>
            <div><dt>Mes pasado</dt><dd><?= $dinero($g['anterior']) ?></dd></div>
        </dl>
    </div>
    <div class="gia-lee" data-gia-lee data-base="<?= esc($leeHoy, 'attr') ?>"><?= esc($leeHoy) ?></div>
    <div class="gia-graf" role="img" aria-label="Gasto por día de los últimos <?= count($g['dias']) ?> días">
        <?php foreach ($g['dias'] as $i => $d): ?><span data-gia-dia="<?= $fecha($d['fecha']) . ' · ' . $dinero($d['coste']) . ' · ' . $d['n'] . ($d['n'] === 1 ? ' llamada' : ' llamadas') ?>"<?= $i === $ultimo ? ' class="hoy"' : '' ?>><i style="--h:<?= $altos[$i] ?>%"></i></span><?php endforeach; ?>
    </div>
    <div class="gia-eje"><span><?= $fecha($g['dias'][0]['fecha']) ?></span><span>hoy</span></div>
    <div class="gia-webs">
        <?php foreach ($g['webs'] as $n => $c): ?><div><span><?= $n ?></span><b><?= $dinero($c) ?></b></div><?php endforeach; ?>
    </div>
    <?php if ($usos): ?>
        <h6>En qué se va <span><?= $g['llamadas'] ?> <?= $g['llamadas'] === 1 ? 'llamada' : 'llamadas' ?></span></h6>
        <ul>
            <?php foreach ($usos as $n => $c): ?>
                <li><span><?= esc($n) ?></span><b><?= $dinero($c) ?></b><i style="--w:<?= max(1, round($c / $maxUso * 100)) ?>%"></i></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p>Este mes aún no hay llamadas a la IA.</p>
    <?php endif; ?>
</div>
<?php if ($vez === 1): ?>
<script>
(function () {
    // Se coloca bajo su botón: el popover vive en la capa superior y no lo recorta el riel.
    document.addEventListener('toggle', function (e) {
        var p = e.target;
        if (!p.classList || !p.classList.contains('gia-pop') || e.newState !== 'open') return;
        var b = document.querySelector('[popovertarget="' + p.id + '"]').getBoundingClientRect();
        p.style.left = Math.max(8, Math.min(b.left, document.documentElement.clientWidth - p.offsetWidth - 8)) + 'px';
        p.style.top = (b.bottom + 8) + 'px';
    }, true);
    document.addEventListener('pointerover', function (e) {
        var p = e.target.closest && e.target.closest('.gia-pop');
        if (!p) return;
        var d = e.target.closest('[data-gia-dia]'), l = p.querySelector('[data-gia-lee]');
        l.textContent = d ? d.getAttribute('data-gia-dia') : l.getAttribute('data-base');
    });
})();
</script>
<?php endif; ?>
