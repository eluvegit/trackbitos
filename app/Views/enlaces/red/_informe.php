<?php
/**
 * Lo que la colección ofrece para un frente o una consulta.
 * @var array $f frente · @var array $items enlaces por id · @var array $gruposF grupos por id
 * Lo marcado como «ya lo sé» o «no me vale» se aparta, no desaparece.
 */
$i = $f['informe'];
$fuera = static fn ($x) => in_array($items[$x['enlace']]['marca'] ?? '', ['sabido', 'no'], true);
$hay = array_filter($i['items'] ?? [], static fn ($x) => isset($items[$x['enlace']]));
$dentro = array_filter($hay, static fn ($x) => !$fuera($x));
$aparte = array_filter($hay, $fuera);
$sorpresas = array_filter($i['sorpresas'] ?? [], static fn ($x) => isset($items[$x['enlace']]) && !$fuera($x));
$grupos = array_intersect_key($gruposF, array_flip($i['grupos'] ?? []));
?>
<?php if (!empty($i['lectura'])): ?><p class="er-lectura"><?= esc($i['lectura']) ?></p><?php endif; ?>
<?php if ($dentro): ?>
    <p class="er-leyenda"><span><i class="bi bi-hand-thumbs-up"></i>me sirvió</span><span><i class="bi bi-check2-all"></i>ya lo sé</span><span><i class="bi bi-x-lg"></i>no me vale</span><span>Márcalos y afino la siguiente tanda.</span></p>
    <div class="er-rejilla"><?php foreach ($dentro as $x) echo red_item($items[$x['enlace']], ['texto' => $x['texto'], 'papel' => $x['papel']]); ?></div>
<?php else: ?>
    <p class="er-nada">Ya has repasado todo lo que te propuse aquí. Pide otra tanda con «Dame otros».</p>
<?php endif; ?>

<?php if ($sorpresas): ?>
    <h3 class="er-h3">No lo habrías buscado</h3>
    <div class="er-rejilla"><?php foreach ($sorpresas as $x) echo red_item($items[$x['enlace']], ['texto' => $x['texto']]); ?></div>
<?php endif; ?>

<?php if (!empty($i['cruce']['texto'])): ?>
    <div class="er-idea">
        <b><i class="bi bi-intersect"></i>Crúzalo con otra cosa</b>
        <p><?= red_texto($i['cruce']['texto'], $items) ?></p>
        <?php if (!empty($i['cruce']['enlaces'])): ?>
            <ul><?php foreach ($i['cruce']['enlaces'] as $id): if (empty($items[$id])) continue; ?><li><a href="<?= esc(red_url($items[$id]), 'attr') ?>" target="_blank" rel="noopener"><?= esc($items[$id]['titulo']) ?></a></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php if (!empty($i['hueco'])): ?><p class="er-hueco"><b>Te falta:</b> <?= red_texto($i['hueco'], $items) ?></p><?php endif; ?>
<?php if ($grupos): ?>
    <div class="er-sigue"><span>Sigue tirando del hilo:</span><?php foreach ($grupos as $g): ?><a class="en-chip" href="<?= site_url('enlaces/descubre/grupo/' . $g['id']) ?>"><?= esc($g['nombre']) ?> <small><?= (int) $g['total'] ?></small></a><?php endforeach; ?></div>
<?php endif; ?>
<?php if ($aparte): ?>
    <details class="er-aparte"><summary>Apartados (<?= count($aparte) ?>)</summary><div class="er-rejilla"><?php foreach ($aparte as $x) echo red_item($items[$x['enlace']], ['texto' => $x['texto'], 'papel' => $x['papel']]); ?></div></details>
<?php endif; ?>
