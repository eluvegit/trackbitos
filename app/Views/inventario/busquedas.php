<?= $this->extend('layouts/inventario') ?>

<?= $this->section('titulo') ?>Búsquedas<?= $this->endSection() ?>

<?= $this->section('contenido') ?>
<?php
    $fila = static function (array $b, string $detalle): string {
        $url = inventario_url('buscar?' . http_build_query(['q' => $b['texto']] + ($b['con_ia'] ? ['modo' => 'ia'] : [])));
        $n   = (int) $b['resultados'];

        return '<li><a href="' . esc($url, 'attr') . '">'
            . '<i class="bi ' . ($b['con_ia'] ? 'bi-stars' : 'bi-search') . '"></i>'
            . '<span class="inv-busqueda-texto">' . esc($b['texto'])
            . '<small class="' . ($n === 0 ? 'sin' : '') . '">' . ($n === 0 ? 'Sin resultados' : ($n === 1 ? '1 pieza' : $n . ' piezas')) . '</small></span>'
            . '<span class="inv-busqueda-detalle">' . esc($detalle) . '</span></a></li>';
    };
?>
<div class="inv-chips">
    <?php foreach ([7 => 'Última semana', 30 => 'Último mes', 365 => 'Último año'] as $d => $texto): ?>
        <a href="<?= inventario_url('busquedas?dias=' . $d) ?>" class="inv-chip <?= $dias === $d ? 'activo' : '' ?>"><?= $texto ?></a>
    <?php endforeach; ?>
</div>

<div class="inv-busquedas">
    <section>
        <h2>Lo más buscado</h2>
        <?php if ($mas === []): ?><p class="inv-contador">No hay búsquedas en estas fechas.</p><?php endif; ?>
        <ol>
            <?php foreach ($mas as $b): ?>
                <?= $fila($b, (int) $b['veces'] === 1 ? '1 vez' : (int) $b['veces'] . ' veces') ?>
            <?php endforeach; ?>
        </ol>
    </section>
    <section>
        <h2>Últimas búsquedas</h2>
        <?php if ($ultimas === []): ?><p class="inv-contador">Todavía no se ha buscado nada.</p><?php endif; ?>
        <ol>
            <?php foreach ($ultimas as $b): ?>
                <?= $fila($b, date('d/m H:i', strtotime($b['created_at']))) ?>
            <?php endforeach; ?>
        </ol>
    </section>
</div>
<?= $this->endSection() ?>
