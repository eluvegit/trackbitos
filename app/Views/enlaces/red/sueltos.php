<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php
// Los recién colocados salen arriba con su grupo; abajo, el resto de sueltos sin repetirlos.
$items    = array_diff_key($items, $recientes);
$probados = count(array_filter($items, static fn ($e) => $e['ensena'] !== null)); // los demás aún no se han mirado
$pend     = $faltan + $porLeer;
$sub      = $probados . ($probados === 1 ? ' enlace no encajó' : ' enlaces no encajaron') . ' en ningún grupo'
    . ($probados < count($items) ? ' y ' . (count($items) - $probados) . ' aún no tienen ficha' : '') . '. Con la carpeta los pones en uno.';
?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'temas', 'titulo' => 'Sin grupo', 'sub' => '<span>' . esc($sub) . '</span>', 'migas' => ['Descubre' => site_url('enlaces/descubre'), 'Qué tengo' => site_url('enlaces/descubre/temas'), 'Sin grupo' => null]], ['saveData' => false]) ?>

    <?php if ($pend && $conIA): ?>
        <section class="fv-panel er-colocar">
            <p class="er-nada"><b><?= $pend ?></b> <?= $pend === 1 ? 'enlace está' : 'enlaces están' ?> sin ficha<?= $porLeer ? ' (' . $porLeer . ' sin título: primero miro en la web qué son)' : '' ?>. Los que guardas desde el formulario se colocan solos; estos puedes colocarlos ahora. Puedes cerrar la página a medias: lo hecho queda.</p>
            <div class="er-sigue">
                <button type="button" class="fv-btn fv-btn-pri" data-colocar><i class="bi bi-magic"></i><span>Colocarlos en sus grupos</span></button>
                <span class="er-estado" aria-live="polite"></span>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($recientes): ?>
        <section class="rc-sec">
            <div class="er-cab2"><h2>Recién colocados</h2></div>
            <p class="er-hueco">Los últimos que ha colocado la IA. Si alguno no va ahí, con la carpeta lo mueves.</p>
            <div class="er-rejilla">
                <?php foreach ($recientes as $e):
                    $gs = $e['grupos'] ?? [];
                    echo red_item($e, ['grupo' => (int) array_key_first($gs), 'rotulo' => $gs ? 'En «' . implode('» y «', $gs) . '»' : 'No encajó en ningún grupo']);
                endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="rc-sec">
        <?php if ($recientes): ?><div class="er-cab2"><h2>El resto sin grupo</h2></div><?php endif; ?>
        <div class="er-rejilla"><?php foreach ($items as $e) echo red_item($e, ['grupo' => 0]); ?></div>
    </section>
    <?= view('enlaces/red/_mover', ['grupos' => $grupos], ['saveData' => false]) ?>
</div>
<?php $this->endSection(); ?>
