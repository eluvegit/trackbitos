<?php
/**
 * Tarjetas de la galería (también las que se añaden con «Ver más»).
 *
 * @var array $imagenes filas de inspiracion_imagenes
 */
use App\Services\InspiracionServicio;

foreach ($imagenes as $i):
    $r = max(.45, min(2.6, $i['ancho'] / max(1, $i['alto'])));
    $titulo = $i['titulo'] !== '' ? $i['titulo'] : 'Sin clasificar';
?>
<figure class="in-img" data-id="<?= (int) $i['id'] ?>" style="--r:<?= number_format($r, 3, '.', '') ?>;--t:<?= esc($i['tono'], 'attr') ?>">
    <a href="<?= site_url('inspiracion/' . $i['id']) ?>" title="<?= esc($titulo, 'attr') ?>"><img src="<?= InspiracionServicio::url($i['mini']) ?>" alt="<?= esc($titulo, 'attr') ?>" loading="lazy" draggable="false"></a>
    <button type="button" class="in-sel" aria-pressed="false" aria-label="Seleccionar"><i class="bi bi-check-lg"></i></button>
    <i class="bi bi-star-fill in-fav"<?= $i['favorita'] ? '' : ' hidden' ?>></i>
    <figcaption><?= esc($titulo) ?></figcaption>
</figure>
<?php endforeach; ?>
