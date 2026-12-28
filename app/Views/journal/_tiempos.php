<?php
/**
 * Tiempos de un toque para las ventanas de añadir tiempo del Journal: rellena
 * el campo de minutos y pulsa el botón de guardar de esa misma ventana.
 *
 * @var string $campo  id del input de minutos
 * @var string $boton  id del botón de guardar
 */
$tiempos = [5 => '5 min', 10 => '10 min', 15 => '15 min', 20 => '20 min', 30 => '30 min', 45 => '45 min', 60 => '1 h', 90 => '1 h 30', 120 => '2 h'];
?>
<div class="jn-tiempos" data-campo="<?= esc($campo, 'attr') ?>" data-boton="<?= esc($boton, 'attr') ?>">
    <?php foreach ($tiempos as $min => $txt): ?>
        <button type="button" class="btn btn-outline-secondary" data-min="<?= $min ?>"><?= $txt ?></button>
    <?php endforeach; ?>
</div>
<script>
(caja => caja.addEventListener('click', e => {
    const b = e.target.closest('[data-min]');
    const guardar = document.getElementById(caja.dataset.boton);
    if (!b || guardar.disabled) return;
    document.getElementById(caja.dataset.campo).value = b.dataset.min;
    guardar.click();
}))(document.currentScript.previousElementSibling);
</script>
