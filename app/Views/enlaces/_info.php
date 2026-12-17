<?php
/**
 * Lo que cuenta el propio enlace (miniatura, autor, texto original), en el
 * formulario. Lo devuelve EnlacesInfo::ver().
 * @var array $i fila de enlaces_info
 */
$img = \App\Services\EnlacesInfoService::imagenUrl($i['imagen']);
$texto = (string) ($i['texto'] ?? '');
$meta = array_filter([
    $i['autor'],
    $i['duracion'] ? enl_duracion($i['duracion']) : '',
    $i['publicado'] ? date('d/m/Y', strtotime($i['publicado'])) : '',
]);
?>
<?php if ($img): ?><img src="<?= esc($img, 'attr') ?>" alt="" width="96" height="96"><?php endif; ?>
<div>
    <?php if ($i['titulo']): ?><b><?= esc(mb_strimwidth($i['titulo'], 0, 120, '…')) ?></b><?php endif; ?>
    <?php if ($meta): ?><small><?= esc(implode(' · ', $meta)) ?></small><?php endif; ?>
    <?php if ($texto !== '' && $texto !== $i['titulo']): ?><p><?= esc(mb_strimwidth($texto, 0, 260, '…')) ?></p><?php endif; ?>
</div>
