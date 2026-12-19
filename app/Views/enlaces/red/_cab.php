<?php
/**
 * Cabecera de Descubre: la común de Enlaces + las secciones propias.
 * @var string $sec para_ti | temas | cruces | frentes
 * @var string $titulo · @var string $sub · @var string $acciones · @var array $migas
 * @var int $pendientes enlaces sin colocar: la página coloca una tanda por detrás
 */
$v = static fn (string $f) => base_url('assets/' . $f) . '?v=' . (@filemtime(FCPATH . 'assets/' . $f) ?: 1);
$secciones = [
    'para_ti' => ['Para ti', 'enlaces/descubre', 'bi-stars'],
    'temas'   => ['Qué tengo', 'enlaces/descubre/temas', 'bi-grid-3x3-gap'],
    'cruces'  => ['Cruces', 'enlaces/descubre/cruces', 'bi-intersect'],
    'frentes' => ['Frentes', 'enlaces/descubre/frentes', 'bi-signpost-split'],
];
?>
<?= view('enlaces/_cabecera', ['activa' => 'descubre', 'titulo' => $titulo, 'sub' => $sub ?? '', 'acciones' => $acciones ?? '', 'migas' => $migas ?? []], ['saveData' => false]) ?>
<link rel="stylesheet" href="<?= $v('css/enlaces-red.css') ?>">
<script src="<?= $v('js/enlaces-red.js') ?>" defer></script>
<nav class="en-pills er-sec" data-base="<?= site_url('enlaces/descubre') ?>"<?= !empty($pendientes) ? ' data-pendientes="' . (int) $pendientes . '"' : '' ?> aria-label="Secciones de Descubre">
    <?php foreach ($secciones as $k => [$txt, $r, $ico]): ?>
        <a href="<?= site_url($r) ?>" class="en-chip<?= $k === $sec ? ' on' : '' ?>"><i class="bi <?= $ico ?>"></i><?= $txt ?></a>
    <?php endforeach; ?>
</nav>
