<?php /** @var array $c cruce · @var array $items enlaces nombrados en la idea */ ?>
<article class="er-cruce<?= $c['estado'] === 'guardado' ? ' guardado' : '' ?>" data-cruce="<?= (int) $c['id'] ?>">
    <div class="er-cruce-g">
        <a href="<?= site_url('enlaces/descubre/grupo/' . $c['grupo_a']) ?>"><?= esc($c['nombre_a']) ?><small><?= esc($c['tema_a']) ?></small></a>
        <i class="bi bi-plus-lg"></i>
        <a href="<?= site_url('enlaces/descubre/grupo/' . $c['grupo_b']) ?>"><?= esc($c['nombre_b']) ?><small><?= esc($c['tema_b']) ?></small></a>
    </div>
    <p><?= red_texto($c['idea'], $items ?? []) ?></p>
    <div class="er-pie">
        <button type="button" class="fv-btn fv-btn-sm" data-cruce-estado="guardado" aria-pressed="<?= $c['estado'] === 'guardado' ? 'true' : 'false' ?>"><i class="bi bi-bookmark<?= $c['estado'] === 'guardado' ? '-fill' : '' ?>"></i>Me la guardo</button>
        <button type="button" class="fv-btn fv-btn-sm" data-cruce-estado="descartado"><i class="bi bi-x-lg"></i>No me dice nada</button>
    </div>
</article>
