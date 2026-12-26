<?php
/**
 * Un enlace en Descubre: título, qué sacar de él y las tres marcas.
 * @var array $e fila de RedEnlaces::items()
 * @var array $o texto (por qué te lo ofrezco; si falta, la ficha), papel, rotulo, grupo
 */
use App\Libraries\RedEnlaces;

$papel = RedEnlaces::PAPELES[$o['papel'] ?? ''] ?? null;
$dom   = enl_dominio($e['url']);
$texto = trim((string) ($o['texto'] ?? ''));
$ficha = trim((string) ($e['sirve_para'] ?? ''));
$orig  = trim((string) ($e['info_texto'] ?? '')); // sin ficha: al menos, lo que dice el propio enlace
$meta  = array_filter([$dom, $e['info_autor'] ?? '', $e['tipo'], $e['nivel']]);
$mini  = enl_mini(['imagen' => $e['info_imagen'] ?? '', 'duracion' => $e['info_duracion'] ?? 0], red_url($e));
?>
<article class="er-item<?= $mini ? ' con-mini' : '' ?><?= $e['marca'] ? ' m-' . $e['marca'] : '' ?>" data-item="<?= (int) $e['id'] ?>">
    <?= $mini ?>
    <?php if ($papel): ?><div class="er-papel"><i class="bi <?= $papel[1] ?>"></i><?= $papel[0] ?></div>
    <?php elseif (!empty($o['rotulo'])): ?><div class="er-papel"><?= esc($o['rotulo']) ?></div><?php endif; ?>
    <a class="er-t" href="<?= esc(red_url($e), 'attr') ?>" target="_blank" rel="noopener"><?= esc(trim((string) $e['titulo']) ?: (trim((string) ($e['info_titulo'] ?? '')) ?: $dom)) ?></a><?= function_exists('enl_marca_ia') ? enl_marca_ia($e) : '' ?>
    <p><?= $texto !== '' ? red_texto($texto) : esc($ficha ?: mb_strimwidth($orig, 0, 200, '…') ?: 'Todavía sin ficha.') ?></p>
    <div class="er-pie">
        <span class="er-meta"><?= esc(implode(' · ', $meta)) ?><?php if (($e['certeza'] ?? '') === 'baja'): ?> · <span title="Solo conozco su título, así que puede que no vaya de esto">poca información</span><?php endif; ?></span>
        <span class="er-marcas">
            <?php foreach (['sirvio' => 'bi-hand-thumbs-up', 'sabido' => 'bi-check2-all', 'no' => 'bi-x-lg'] as $k => $ico): ?>
                <button type="button" data-marca="<?= $k ?>" aria-pressed="<?= $e['marca'] === $k ? 'true' : 'false' ?>" title="<?= RedEnlaces::MARCAS[$k] ?>"><i class="bi <?= $ico ?>"></i><span><?= RedEnlaces::MARCAS[$k] ?></span></button>
            <?php endforeach; ?>
            <button type="button" data-hilo title="Tira del hilo: con qué conecta"><i class="bi bi-bezier2"></i></button>
            <?php // La vuelta se pone al pulsar: el item puede venir pintado por AJAX y la URL útil es la de la pestaña. ?>
            <a href="<?= site_url('enlaces/editar/' . (int) $e['id']) ?>" title="Editar o borrar" onclick="this.href=this.href.split('?')[0]+'?volver='+encodeURIComponent(location.href)"><i class="bi bi-pencil"></i></a>
            <?php if (isset($o['grupo'])): ?><button type="button" data-mover="<?= (int) $o['grupo'] ?>" title="<?= $o['grupo'] ? 'Mover o quitar del grupo' : 'Poner en un grupo' ?>"><i class="bi bi-folder-symlink"></i></button><?php endif; ?>
        </span>
    </div>
</article>
