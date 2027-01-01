<?php
/**
 * Carpetas del catálogo en estilo nuevo (silo-portada.css), en tres formas:
 * lista2 (fila con miniatura), galeria2 (ficha con foto) y miniaturas
 * (mosaico con el nombre completo). Por fecha, separadas por años.
 *
 * @var array  $piezas          SiloPiezaModel::buscar()
 * @var array  $proxiesPorPieza pieza_id => miniaturas, la portada primero
 * @var string $vista
 * @var array  $filtros         solo se mira `orden`
 * @var ?array $unidad          si se pinta dentro de una unidad
 */
$contenidos = ['fotos' => ['Fotos', 'image'], 'videos' => ['Vídeos', 'camera-video'], 'montajes' => ['Montajes', 'film']];

$grupos = [];
foreach ($piezas as $p) {
    $grupos[$filtros['orden'] === 'anio' ? (substr((string) $p['fecha'], 0, 4) ?: 'Sin fecha') : ''][] = $p;
}
?>
<?php if (! $piezas): ?>
    <div class="sv-panel sv-vacio">No hay ninguna carpeta con esos filtros.</div>
<?php endif; ?>

<?php foreach ($grupos as $anio => $lista): ?>
    <?php if ($anio !== ''): ?><h2 class="sp-anio"><?= esc($anio) ?> <span><?= count($lista) ?></span></h2><?php endif; ?>
    <div class="<?= ['galeria2' => 'sp-fichas', 'miniaturas' => 'sp-mosaicos'][$vista] ?? 'sp-lista' ?>">
        <?php foreach ($lista as $p): ?>
            <?php
            $partes = silo_carpeta_partes($p);
            $titulo = silo_titulo_carpeta($partes);
            $tamano = silo_formatear_tamano($p['tamano_bytes'] ?? null);
            $fotos  = array_slice($proxiesPorPieza[(int) $p['id']] ?? [], 0, $vista === 'miniaturas' ? 5 : 1);
            $casan  = array_column($p['ficheros_coincidentes'] ?? [], 'nombre');

            // Lo que ya hace de título no se repite debajo.
            $meta = [];
            foreach ([
                ['calendar-event', $partes['temas'] ? $partes['eventos'] : []],
                ['geo-alt', $partes['temas'] || $partes['eventos'] ? $partes['lugares'] : []],
                ['people', $partes['personas']],
                ['tag', array_merge([], ...array_values($partes['otros']))],
            ] as [$ico, $valores]) {
                if ($valores) {
                    $meta[] = [$ico, implode(', ', $valores)];
                }
            }
            $categoria = $partes['categoria'] !== $titulo ? $partes['categoria'] : '';
            ?>
            <a class="sp-c" href="<?= site_url('silo/' . $p['id']) . (isset($unidad) ? '?desde=' . (int) $unidad['id'] : '') ?>" title="<?= esc($p['nombre_carpeta'], 'attr') ?>">
                <span class="sp-foto" data-n="<?= count($fotos) ?>">
                    <?php foreach ($fotos as $f): ?><img src="<?= esc(silo_proxy_url($f['url']), 'attr') ?>" alt="" loading="lazy" decoding="async"><?php endforeach; ?>
                    <?php if (! $fotos): ?><i class="bi bi-folder2"></i><?php endif; ?>
                </span>
                <?php if ($vista === 'miniaturas'): ?>
                    <span class="sp-chips"><b>#<?= esc($p['id_negocio']) ?></b><?php if ($partes['anio'] !== ''): ?><b><?= esc($partes['anio']) ?></b><?php endif; ?><?php if ($casan): ?><b><i class="bi bi-search"></i> <?= count($casan) ?></b><?php endif; ?><b><?= esc($tamano) ?></b></span>
                    <span class="sp-pie"><?= esc($p['nombre_carpeta']) ?></span>
                <?php else: ?>
                    <span class="sp-txt">
                        <strong><?= esc($titulo) ?></strong>
                        <span class="sp-meta"><?= esc(silo_fecha_carpeta($p)) ?><?php if ($categoria !== ''): ?> · <?= esc($categoria) ?><?php endif; ?></span>
                        <?php if ($meta): ?><span class="sp-meta sp-mas"><?php foreach ($meta as [$ico, $t]): ?><span><i class="bi bi-<?= $ico ?>"></i><?= esc($t) ?></span><?php endforeach; ?></span><?php endif; ?>
                        <?php if ($casan): ?>
                            <span class="sp-casan"><i class="bi bi-search"></i><b><?= count($casan) ?> <?= count($casan) === 1 ? 'fichero' : 'ficheros' ?>:</b> <?= esc(implode(' · ', array_slice($casan, 0, $vista === 'galeria2' ? 2 : 8))) ?><?php $resto = count($casan) - ($vista === 'galeria2' ? 2 : 8); if ($resto > 0): ?> y <?= $resto ?> más<?php endif; ?></span>
                        <?php endif; ?>
                    </span>
                    <span class="sp-cont"><?php foreach ($partes['contenido'] as $c): ?><span title="<?= $contenidos[$c][0] ?>"><i class="bi bi-<?= $contenidos[$c][1] ?>"></i><em><?= $contenidos[$c][0] ?></em></span><?php endforeach; ?></span>
                    <span class="sp-datos"><b>#<?= esc($p['id_negocio']) ?></b><small><?= esc($tamano) ?></small></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>
<?php endforeach; ?>
