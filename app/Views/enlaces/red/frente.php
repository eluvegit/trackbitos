<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
/** Un frente o una consulta, con lo que la colección ofrece para ello. */
$activo = $f['estado'] === 'activo';
$id = (int) $f['id'];
$exp = $f['propuesta']['experimento'] ?? '';
$boton = $activo
    ? '<button type="button" class="fv-btn" data-frente-estado="pausado" data-id="' . $id . '" data-recarga>Pausar</button>'
    : '<button type="button" class="fv-btn" data-frente-estado="activo" data-id="' . $id . '" data-recarga><i class="bi bi-pin-angle"></i>' . ($f['estado'] === 'pausado' ? 'Retomar' : 'Tenerlo como frente') . '</button>';
$consulta = $f['estado'] === 'consulta'; // la pregunta puede ser larga: no va de titular
$larga = $consulta || $f['descripcion'] !== $f['titulo'] ? '<span>' . red_texto($f['descripcion'], $items) . '</span>' : '';
?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'frentes', 'titulo' => $consulta ? 'Esto tienes guardado' : esc($f['titulo']), 'sub' => $larga, 'acciones' => $boton,
        'migas' => ['Descubre' => site_url('enlaces/descubre'), 'Frentes' => site_url('enlaces/descubre/frentes'), mb_strimwidth($f['titulo'], 0, 40, '…') => null]], ['saveData' => false]) ?>

    <?php if ($exp): ?><div class="er-idea"><b><i class="bi bi-cup-hot"></i>Primer experimento</b><p><?= red_texto($exp, $items) ?></p></div><?php endif; ?>

    <div class="fv-panel er-panel">
        <?php if ($f['informe']): ?>
            <?= view('enlaces/red/_informe', ['f' => $f, 'items' => $items, 'gruposF' => $gruposF], ['saveData' => false]) ?>
        <?php else: ?><p class="er-nada">Aún no he mirado qué tienes guardado para esto.</p><?php endif; ?>
        <div class="er-acc">
            <button type="button" class="fv-btn<?= $f['informe'] ? '' : ' fv-btn-pri' ?>" data-pensar="<?= $id ?>"><i class="bi bi-arrow-repeat"></i><span><?= $f['informe'] ? 'Dame otros' : 'Mira qué tengo' ?></span></button>
            <span class="er-estado" role="status"></span>
            <?php if ($f['informe_at']): ?><small><?= esc(enl_hace($f['informe_at'])) ?></small><?php endif; ?>
        </div>
    </div>

    <?php if (! empty($recopilar)): ?>
        <?= view('enlaces/red/_todo', ['f' => $f, 'todo' => $todo ?? null, 'doc' => $doc ?? null, 'todoItems' => $todoItems ?? [], 'nuevos' => $nuevos ?? 0], ['saveData' => false]) ?>
    <?php endif; ?>

    <details class="er-aparte"><summary>Cambiar lo que te conté</summary>
        <form method="post" action="<?= site_url('enlaces/descubre/frente/' . $id) ?>" class="fv-panel rc-form">
            <?= csrf_field() ?>
            <label class="rc-campo"><span>En qué andas</span><input class="fv-input" name="titulo" maxlength="200" required value="<?= esc($f['titulo'], 'attr') ?>"></label>
            <label class="rc-campo"><span>Más detalle</span><textarea class="fv-input" name="descripcion" rows="4"><?= esc($f['descripcion']) ?></textarea></label>
            <div class="rc-pie"><button class="fv-btn fv-btn-pri">Guardar</button></div>
        </form>
    </details>
</div>
<?php $this->endSection(); ?>
