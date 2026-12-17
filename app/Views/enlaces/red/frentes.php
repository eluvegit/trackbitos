<?php $this->extend('layouts/default'); ?>
<?php $this->section('content'); ?>
<?php /** Frentes: lo que llevas, lo que podrías empezar, lo que has preguntado y cómo eres. */ ?>
<div class="fv rc">
    <?= view('enlaces/red/_cab', ['sec' => 'frentes', 'titulo' => 'Frentes', 'sub' => '<span>Lo que llevas entre manos manda en lo que te ofrezco.</span>'], ['saveData' => false]) ?>

    <section class="rc-sec">
        <h2 class="er-h2">Lo que llevas ahora</h2>
        <div class="rc-hist">
            <?php foreach ($activos as $f): $on = $f['estado'] === 'activo'; ?>
                <div class="er-fila<?= $on ? '' : ' pausado' ?>">
                    <a href="<?= site_url('enlaces/descubre/frente/' . $f['id']) ?>"><b><?= esc($f['titulo']) ?></b><span><?= esc(mb_strimwidth((string) $f['descripcion'], 0, 150, '…')) ?></span></a>
                    <button type="button" class="fv-btn fv-btn-sm" data-frente-estado="<?= $on ? 'pausado' : 'activo' ?>" data-id="<?= (int) $f['id'] ?>" data-recarga><?= $on ? 'Pausar' : 'Retomar' ?></button>
                </div>
            <?php endforeach; ?>
        </div>
        <details class="er-aparte"><summary>Añadir un frente</summary>
            <form method="post" action="<?= site_url('enlaces/descubre/frente') ?>" class="fv-panel rc-form">
                <?= csrf_field() ?>
                <label class="rc-campo"><span>En qué andas</span><input class="fv-input" name="titulo" maxlength="200" required></label>
                <label class="rc-campo"><span>Cuéntame más, si quieres</span><textarea class="fv-input" name="descripcion" rows="3"></textarea></label>
                <div class="rc-pie"><button class="fv-btn fv-btn-pri">Añadir</button></div>
            </form>
        </details>
    </section>

    <?php foreach (['guardado' => ['Ya lo guardaste y no lo has explorado', 'bi-archive'], 'fuera' => ['No está en tu colección, pero te pega', 'bi-compass']] as $origen => [$tit, $ico]):
        $lista = array_filter($propuestos, static fn ($f) => ($f['propuesta']['origen'] ?? '') === $origen); if (!$lista) continue; ?>
        <section class="rc-sec">
            <h2 class="er-h2"><?= $tit ?></h2>
            <div class="er-rejilla">
                <?php foreach ($lista as $f): $p = $f['propuesta']; ?>
                    <article class="er-prop">
                        <b><?= esc($f['titulo']) ?></b>
                        <p><?= red_texto($f['descripcion'], $items) ?></p>
                        <div class="er-idea"><b><i class="bi bi-cup-hot"></i>Pruébalo en una tarde</b><p><?= red_texto($p['experimento'], $items) ?></p></div>
                        <?php if (!empty($p['enlaces'])): ?><ul><?php foreach ($p['enlaces'] as $id): if (empty($items[$id])) continue; ?><li><a href="<?= esc(red_url($items[$id]), 'attr') ?>" target="_blank" rel="noopener"><?= esc($items[$id]['titulo']) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
                        <?php if (!empty($p['buscar'])): ?><p class="er-hueco"><b>Busca:</b> <?= esc($p['buscar']) ?></p><?php endif; ?>
                        <div class="er-pie">
                            <button type="button" class="fv-btn fv-btn-sm fv-btn-pri" data-frente-estado="activo" data-id="<?= (int) $f['id'] ?>" data-ir="<?= site_url('enlaces/descubre/frente/' . $f['id']) ?>">Me apunto</button>
                            <button type="button" class="fv-btn fv-btn-sm" data-frente-estado="descartado" data-id="<?= (int) $f['id'] ?>">No me llama</button>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>

    <?php if ($consultas): ?>
        <section class="rc-sec">
            <h2 class="er-h2">Lo que me has preguntado</h2>
            <div class="rc-hist"><?php foreach ($consultas as $f): ?>
                <div class="er-fila"><a href="<?= site_url('enlaces/descubre/frente/' . $f['id']) ?>"><b><?= esc($f['titulo']) ?></b><span><?= esc(enl_hace($f['created_at'])) ?></span></a>
                    <button type="button" class="fv-ibtn" data-frente-estado="descartado" data-id="<?= (int) $f['id'] ?>" title="Quitar de la lista"><i class="bi bi-x-lg"></i></button></div>
            <?php endforeach; ?></div>
        </section>
    <?php endif; ?>

    <details class="er-aparte">
        <summary>Qué sé de ti</summary>
        <form method="post" action="<?= site_url('enlaces/descubre/frentes/perfil') ?>" class="fv-panel rc-form">
            <?= csrf_field() ?>
            <label class="rc-campo"><span>La IA lo lee antes de elegir enlaces. Corrígelo como quieras.</span><textarea class="fv-input" name="perfil" rows="5"><?= esc($perfil) ?></textarea></label>
            <div class="rc-pie"><button class="fv-btn fv-btn-pri">Guardar</button></div>
        </form>
    </details>
</div>
<?php $this->endSection(); ?>
