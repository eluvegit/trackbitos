<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<?php
/**
 * Inspiración — un tablero: lienzo libre. x, y, w van en milésimas del ancho.
 *
 * @var array $t
 * @var array $piezas con titulo, fichero, mini, ancho, alto, tono
 */
use App\Services\InspiracionServicio;
?>
<div class="fv rc in" id="tablero">
    <?= view('inspiracion/_cabecera', [
        'migas'    => ['Tableros' => site_url('inspiracion/tableros'), $t['nombre'] => null],
        'titulo'   => esc($t['nombre']),
        'sub'      => '<span id="tbAyuda">Arrastra para mover y tira de la esquina para cambiar el tamaño</span><span class="fv-dot"></span><span id="tbGuardado">Se guarda solo</span>',
        'acciones' => '<button type="button" class="fv-btn in-solo-tactil" id="tbMover" aria-pressed="false"><i class="bi bi-arrows-move"></i>Mover</button>'
                    . '<button type="button" class="fv-btn" id="tbOrdenar"><i class="bi bi-grid-1x2"></i>Ordenar solo</button>'
                    . '<button type="button" class="fv-btn" id="tbLlevar"><i class="bi bi-box-arrow-in-right"></i>Llevar a…</button>'
                    . '<a class="fv-btn fv-btn-pri" href="' . site_url('inspiracion') . '"><i class="bi bi-plus-lg"></i>Añadir</a>',
    ]) ?>

    <div class="in-lienzo" id="tbLienzo">
        <?php foreach ($piezas as $p): ?>
            <div class="in-pieza" tabindex="0" data-id="<?= (int) $p['imagen_id'] ?>" data-x="<?= (int) $p['x'] ?>" data-y="<?= (int) $p['y'] ?>" data-w="<?= (int) $p['w'] ?>" data-z="<?= (int) $p['z'] ?>" data-r="<?= round($p['ancho'] / max(1, $p['alto']), 4) ?>" title="<?= esc($p['titulo'], 'attr') ?>" style="background:<?= esc($p['tono'], 'attr') ?>">
                <img src="<?= InspiracionServicio::url($p['w'] > 420 ? $p['fichero'] : $p['mini']) ?>" alt="<?= esc($p['titulo'], 'attr') ?>" draggable="false">
                <a class="in-pz-ver" href="<?= site_url('inspiracion/' . $p['imagen_id']) ?>" title="Ver la ficha"><i class="bi bi-info-lg"></i></a>
                <button type="button" class="in-pz-quitar" title="Quitar del tablero"><i class="bi bi-x-lg"></i></button>
                <span class="in-pz-asa" title="Cambiar el tamaño"></span>
            </div>
        <?php endforeach; ?>
        <?php if (!$piezas): ?><div class="rc-vacio">Vacío. En la galería, marca imágenes y pulsa «Llevar a…».</div><?php endif; ?>
    </div>

    <div class="in-tb-pie">
        <button type="button" class="fv-gbtn" id="tbNombre"><i class="bi bi-pencil"></i>Cambiar el nombre</button>
        <button type="button" class="fv-gbtn peligro" id="tbBorrar"><i class="bi bi-trash"></i>Borrar el tablero</button>
    </div>

    <dialog class="rc-dialogo" id="tbDNombre" aria-label="Cambiar el nombre"><form class="fv" method="dialog">
        <h3>Cambiar el nombre</h3>
        <input class="fv-input" name="nombre" maxlength="120" required aria-label="Nombre" value="<?= esc($t['nombre'], 'attr') ?>">
        <div class="rc-dialogo-pie"><button type="button" class="fv-btn" data-cancelar>Cancelar</button><button type="submit" class="fv-btn fv-btn-pri">Guardar</button></div>
    </form></dialog>
    <dialog class="rc-dialogo" id="tbDBorrar" aria-label="Borrar el tablero"><form class="fv" method="post" action="<?= site_url("inspiracion/tableros/{$t['id']}/borrar") ?>">
        <h3>¿Borrar este tablero?</h3>
        <p class="t2">Las imágenes siguen en la galería.</p>
        <div class="rc-dialogo-pie"><button type="button" class="fv-btn" data-cancelar>Cancelar</button><button type="submit" class="fv-btn fv-btn-peligro">Borrar</button></div>
    </form></dialog>
    <?= view('inspiracion/_llevar') ?>
</div>
<script>window.INSP = <?= json_encode(['base' => site_url('inspiracion'), 'tablero' => (int) $t['id']]) ?>;</script>
<script src="<?= base_url('assets/js/inspiracion.js') ?>?v=<?= @filemtime(FCPATH . 'assets/js/inspiracion.js') ?>"></script>
<?= $this->endSection() ?>
