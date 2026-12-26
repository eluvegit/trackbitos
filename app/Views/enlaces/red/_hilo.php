<?php
/**
 * «Tira del hilo»: con qué conecta un enlace. Lo mueve enlaces-hilo.js.
 *
 * @var int   $id    enlace del que se tira
 * @var array $hilo  RedEnlaces::hilo()
 * @var bool  $corto solo una muestra, con botón para verlo entero (repaso)
 */
helper(['enlaces', 'enlaces_red']);
$corto  = !empty($corto);
$cerca  = $corto ? array_slice($hilo['cerca'], 0, 1, true) : $hilo['cerca'];
$angulo = $corto ? array_slice($hilo['angulo'], 0, 1, true) : $hilo['angulo'];
$nombre = static fn (array $e) => trim((string) $e['titulo']) ?: (trim((string) ($e['info_titulo'] ?? '')) ?: (enl_dominio($e['url']) ?: $e['url']));
$partes = array_filter([
    ['Más de esto', 'bi-link-45deg', $cerca],
    ['Desde otro ángulo', 'bi-signpost-split', $angulo],
], static fn ($p) => $p[2]);
?>
<div class="en-hilo-cab">
    <button type="button" class="fv-ibtn" data-hilo-atras hidden title="Volver al anterior"><i class="bi bi-arrow-left"></i></button>
    <b><i class="bi bi-bezier2"></i><?= $corto ? 'Conecta con' : 'Tira del hilo' ?></b>
    <span class="en-hilo-de"><?= !$corto && $hilo['item'] ? esc($nombre($hilo['item'])) : '' ?></span>
    <button type="button" class="fv-ibtn" data-hilo-cerrar title="Cerrar"><i class="bi bi-x-lg"></i></button>
</div>

<?php foreach ($partes as [$rotulo, $icono, $lista]): ?>
    <div class="en-hilo-parte">
        <?php if (!$corto): ?><div class="en-hilo-r"><i class="bi <?= $icono ?>"></i><?= $rotulo ?></div><?php endif; ?>
        <?php foreach ($lista as $e): ?>
            <div class="en-hilo-i">
                <?= enl_mini(['imagen' => $e['info_imagen'] ?? '', 'duracion' => $e['info_duracion'] ?? 0], red_url($e)) ?>
                <div>
                    <a class="en-hilo-t" href="<?= esc(red_url($e), 'attr') ?>" target="_blank" rel="noopener" data-hilo-ir="<?= (int) $e['id'] ?>"><?= esc($nombre($e)) ?></a>
                    <small><?= esc(implode(' · ', array_filter([$e['tema'], $e['comparten'] ? 'los une: ' . implode(', ', $e['comparten']) : '']))) ?></small>
                </div>
                <button type="button" class="fv-ibtn" data-hilo-ir="<?= (int) $e['id'] ?>" title="Seguir por aquí sin abrirlo"><i class="bi bi-arrow-right"></i></button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>

<?php if (!$partes): ?><p class="en-hilo-nada">No tengo nada guardado que conecte de verdad con este.</p><?php endif; ?>

<?php if ($corto): ?>
    <button type="button" class="fv-btn fv-btn-sm en-hilo-mas" data-hilo-ir="<?= (int) $id ?>"><i class="bi bi-bezier2"></i>Tira del hilo</button>
<?php else: ?>
    <?php if ($hilo['cruce']): ?>
        <p class="en-hilo-cruce"><b>Crúzalo con <a href="<?= site_url('enlaces/descubre/grupo/' . $hilo['cruce']['otro_id']) ?>"><?= esc($hilo['cruce']['otro']) ?></a>:</b> <?= red_texto($hilo['cruce']['idea'], $hilo['cruce']['items']) ?></p>
    <?php endif; ?>
    <?php if ($hilo['grupos']): ?>
        <div class="en-hilo-g">
            <?php foreach ($hilo['grupos'] as $g): ?><a class="en-chip" href="<?= site_url('enlaces/descubre/grupo/' . $g['id']) ?>"><i class="bi bi-collection"></i><?= esc($g['nombre']) ?> <small><?= (int) $g['total'] ?></small></a><?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
