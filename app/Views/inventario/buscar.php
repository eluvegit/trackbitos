<?= $this->extend('layouts/inventario') ?>

<?= $this->section('titulo') ?>Buscar<?= $this->endSection() ?>

<?= $this->section('cabecera') ?>
<div class="inv-buscador" data-buscador data-preguntar-url="<?= esc(inventario_url('preguntar'), 'attr') ?>"
    data-anotar-url="<?= esc(inventario_url('busqueda'), 'attr') ?>">
    <i class="bi bi-search" data-buscador-icono></i>
    <input type="search" placeholder="Nombre, SK o hueco (E1H2)…" value="<?= esc($q, 'attr') ?>"
        maxlength="200" autocomplete="off" enterkeyhint="search" data-buscar>
    <button type="button" class="inv-limpiar" data-limpiar aria-label="Borrar" hidden><i class="bi bi-x-circle-fill"></i></button>
    <button type="button" class="inv-preguntar" data-preguntar aria-label="Preguntar" hidden><i class="bi bi-arrow-up"></i> <span>Preguntar</span></button>
</div>
<?= $this->endSection() ?>

<?= $this->section('contenido') ?>

<div class="inv-modos" role="group" aria-label="Cómo buscar">
    <button type="button" class="activo" data-modo="nombre" aria-pressed="true"><i class="bi bi-search"></i> Por nombre</button>
    <button type="button" data-modo="ia" aria-pressed="false"><i class="bi bi-stars"></i> Con IA</button>
</div>

<?= view('inventario/_chips', ['categorias' => $categorias, 'modo' => 'filtro', 'activa' => $cat]) ?>

<?php if ($recientes !== [] || logged_in()): ?>
    <div class="inv-recientes" data-recientes>
        <p><i class="bi bi-clock-history"></i> Buscado hace poco
            <?php if (logged_in()): ?><a href="<?= inventario_url('busquedas') ?>">Ver lo más buscado</a><?php endif; ?>
        </p>
        <div class="inv-chips">
            <?php foreach ($recientes as $texto): ?>
                <button type="button" class="inv-chip" data-reciente><?= esc($texto) ?></button>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<div class="inv-ejemplos" data-ejemplos hidden>
    <p>Cuenta con tus palabras qué necesitas. Por ejemplo:</p>
    <div class="inv-chips">
        <?php foreach (['Necesito un casco, ¿qué tengo?', 'Piezas para un ciclista', 'Algo para una comunión'] as $ejemplo): ?>
            <button type="button" class="inv-chip" data-ejemplo><?= esc($ejemplo) ?></button>
        <?php endforeach; ?>
    </div>
</div>

<div class="inv-respuesta" data-respuesta aria-live="polite" hidden>
    <i class="bi bi-stars"></i>
    <p data-respuesta-texto></p>
    <button type="button" class="inv-limpiar" data-respuesta-cerrar aria-label="Quitar la respuesta"><i class="bi bi-x-lg"></i></button>
</div>

<div class="inv-contador-fila">
    <p class="inv-contador" data-contador></p>
    <button type="button" class="inv-chip inv-interruptor <?= $soloStock ? 'activo' : '' ?>" data-solo-stock aria-pressed="<?= $soloStock ? 'true' : 'false' ?>">
        <i class="bi bi-check2-circle"></i> Solo con stock
    </button>
</div>

<div class="inv-piezas" data-resultados>
    <?php foreach ($piezas as $p): ?>
        <?= view('inventario/_pieza', ['p' => $p]) ?>
    <?php endforeach; ?>
</div>

<div class="inv-vacio" data-vacio hidden>
    <i class="bi bi-emoji-frown"></i>
    <p data-vacio-texto>No hay ninguna pieza que coincida.</p>
    <button type="button" class="inv-chip" data-preguntar-vacio><i class="bi bi-stars"></i> Preguntárselo a la IA</button>
</div>
<?= $this->endSection() ?>
