<?php
$t   = static fn ($s) => preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', esc((string) $s));
$rep = static fn (int $n, string $h) => str_repeat($h, max(0, $n));
[$tipo, $d] = [$b[0], $b[1] ?? null];
?>
<?php switch ($tipo): case 'numero': ?>
    <div class="n<?= strlen($d) > 3 ? ' largo' : '' ?>"><?= esc($d) ?></div>
<?php break; case 'texto': ?>
    <p><?= $t($d) ?></p>
<?php break; case 'barras': $max = max(array_column($d, 1)) ?: 1; ?>
    <div class="barras"><?php foreach ($d as $x): ?><div><span><?= esc($x[0]) ?></span><b><?= esc($x[2]) ?></b><i style="width:<?= round($x[1] / $max * 100, 1) ?>%"></i></div><?php endforeach; ?></div>
<?php break; case 'progreso': ?>
    <div class="barras"><?php foreach ($d as $x): ?><div><span><?= esc($x[0]) ?></span><b><?= esc($x[3]) ?></b><u><i style="width:<?= round($x[1] / $x[2] * 100, 1) ?>%"></i></u></div><?php endforeach; ?></div>
<?php break; case 'lista': ?>
    <dl class="lista"><?php foreach ($d as $x): ?><div><dt><?= esc($x[0]) ?></dt><dd><?= esc($x[1]) ?></dd></div><?php endforeach; ?></dl>
<?php break; case 'hojas': ?>
    <div class="hojas"><?php foreach ($d as $x): ?><div><strong><?= $x[0] ?></strong><p><b><?= esc($x[1]) ?></b><?= esc($x[2]) ?></p></div><?php endforeach; ?></div>
<?php break; case 'grupo': ?>
    <div class="grupo"><?php if ($d): ?><h3><?= esc($d) ?></h3><?php endif; ?><ul<?= count($b[2]) > 4 ? ' class="seguida"' : '' ?>><?php foreach ($b[2] as $x): ?><li><?= esc($x) ?></li><?php endforeach; ?></ul></div>
<?php break; case 'cifras': ?>
    <dl class="cifras"><?php foreach ($d as $x): ?><div><dt><?= esc($x[0]) ?></dt><dd><?= esc($x[1]) ?></dd></div><?php endforeach; ?></dl>
<?php break; case 'retos': ?>
    <div class="retos"><?php foreach ($d as $x): ?><div><strong><?= esc($x[0]) ?></strong><p><b><?= esc($x[1]) ?></b><?= esc($x[2]) ?></p></div><?php endforeach; ?></div>
<?php break; case 'esperas': ?>
    <div class="retos"><?php foreach ($d as $x): ?><div><strong><?= $x[0] ?><small>días</small></strong><p><b><?= esc($x[1]) ?></b><?= esc($x[2]) ?></p></div><?php endforeach; ?></div>
<?php break; case 'candados': ?>
    <div class="barras"><?php foreach ($d as $x): ?><div><span><strong><?= esc($x['titulo']) ?></strong></span><b><?= $x['n'] ?> de <?= $x['meta'] ?></b><small><?= esc($x['como']) ?></small><u><i style="width:<?= round($x['n'] / $x['meta'] * 100) ?>%"></i></u></div><?php endforeach; ?></div>
<?php break; case 'columnas': $max = max(array_column($d, 1)) ?: 1; ?>
    <div class="columnas" aria-hidden="true"><?php foreach ($d as $x): ?><div><?= $x[1] ?: '' ?><i style="height:<?= round($x[1] / $max * 80) ?>%"></i><?= $x[0] ?></div><?php endforeach; ?></div>
<?php break; case 'calendario': ?>
    <div class="calendario" aria-hidden="true"><?= $rep($b[2] - 1, '<i></i>') ?><?php for ($i = 1; $i <= $b[3]; $i++): ?><i class="<?= $d[$i] ?? '' ?>"><?= $i ?></i><?php endfor; ?></div>
<?php break; case 'leyenda': ?>
    <p class="leyenda"><i class="a"></i><?= esc($d[0]) ?><i class="b"></i><?= esc($d[1]) ?></p>
<?php break; case 'puntos': ?>
    <div class="puntos" aria-hidden="true"><?= $rep($d, '<i></i>') ?></div>
<?php break; case 'cuadros': ?>
    <div class="cuadros" aria-hidden="true"><?= $rep($d - $b[2], '<i></i>') . $rep($b[2], '<i class="mal"></i>') ?></div>
<?php break; case 'fotogramas': ?>
    <div class="fotogramas" aria-hidden="true"><?= $rep($d, '<i class="si"></i>') . $rep($b[2] - $d, '<i></i>') ?></div>
<?php break; case 'discos': ?>
    <div class="discos" aria-hidden="true"><?= $rep($d, '<i></i>') ?></div>
<?php break; case 'fotos': helper('silo'); ?>
    <div class="fotos"><?php foreach ($d as $x): ?><figure><?php if ($x[2]): ?><img src="<?= esc(silo_proxy_url($x[2]), 'attr') ?>" alt="" loading="lazy" onerror="this.remove()"><?php endif; ?><figcaption><strong><?= esc($x[0]) ?></strong><?= esc($x[1]) ?></figcaption></figure><?php endforeach; ?></div>
<?php break; case 'mural': ?>
    <div class="mural"><?php foreach ($d as $x): ?><img src="<?= esc($x, 'attr') ?>" alt="" loading="lazy" onerror="this.remove()"><?php endforeach; ?></div>
<?php break; case 'reloj': $max = max($d); ?>
    <div class="reloj" aria-hidden="true"><?php for ($i = 0; $i < 24; $i++): $h = ($i + 12) % 24; ?><i class="<?= $d[$h] === $max ? 'pico' : '' ?>" style="height:<?= round($d[$h] / $max * 100) ?>%"></i><?php endfor; ?></div>
    <div class="eje" aria-hidden="true"><span>12 h</span><span>18 h</span><span>0 h</span><span>6 h</span><span>11 h</span></div>
<?php break; endswitch; ?>
