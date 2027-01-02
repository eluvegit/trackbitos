<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css', 'forja.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * Forja: el censo de discos. Arriba la vitrina con todos los discos; debajo, una
 * fila por contenido, con el original y sus copias; luego el árbol de carpetas y lo que solo está en un sitio.
 *
 * @var array|null $censo
 * @var array      $discos    por id
 * @var array      $parejas   original, copias, sin_censar y, si están todos, falta/sobra
 * @var array      $sinCensar etiquetas que aún no se han censado
 * @var array|null $originales qué hay en los originales: tipos [archivos, bytes] y repetido
 *
 * El árbol de carpetas lo monta assets/js/forja-arbol.js con los datos de forja/carpetas.
 */
$tam = static fn ($b): string => str_replace('.', ',', silo_formatear_tamano((int) $b));
$num = static fn ($n): string => number_format((int) $n, 0, ',', '.');
$lista    = static fn (array $x): string => count($x) > 1 ? implode(', ', array_slice($x, 0, -1)) . ' y ' . end($x) : implode('', $x);
$colores  = ['RAW de foto' => 'raw', 'Vídeo' => 'video', 'Foto' => 'foto', 'Audio' => 'audio', 'Catálogos y proyectos' => 'cat', 'Otros' => 'otros'];
$soloAqui = array_filter($discos, static fn ($d) => $d['solo_bytes'] > 0);
usort($soloAqui, static fn ($a, $b) => $b['solo_bytes'] <=> $a['solo_bytes']);
$maxSolo  = max([1, ...array_column($soloAqui, 'solo_bytes')]);

// Cada disco con etiqueta, esté censado o no, y los que no forman pareja con nadie.
$fichas = array_column($discos, null, 'nombre');
foreach ($sinCensar as $e) {
    $fichas[$e['nombre']] = ['nombre' => $e['nombre'], 'nota' => $e['nota'], 'capacidad' => $e['teras'] * 1e12];
}
$enPareja = array_merge(...array_map(static fn ($p) => [$p['original'], ...$p['copias']], $parejas ?: [['original' => '', 'copias' => []]]));
$sueltos  = array_diff_key($fichas, array_flip($enPareja));

// Vitrina: un grupo por pareja, el original delante de sus copias, y al final los sueltos.
$teras   = static fn ($b): string => $b >= 0.95e12 ? str_replace('.', ',', (string) round($b / 1e12, 1)) . ' TB' : round($b / 1e9) . ' GB';
$papeles = [];
foreach ($parejas as $p) {
    $papeles[$p['original']] = 'original';
    $papeles += array_fill_keys($p['copias'], 'copia');
}
$vitrina = array_values($fichas);
$reparto = [];
foreach (['original' => 'originales', 'copia' => 'copias', 'suelto' => 'sin pareja'] as $papel => $texto) {
    $suma = array_sum(array_column(array_filter($vitrina, static fn ($d) => ($papeles[$d['nombre']] ?? 'suelto') === $papel), 'capacidad'));
    if ($suma) {
        $reparto[] = $texto . ' ' . $teras($suma);
    }
}
$grupos = array_map(static fn ($p) => [
    $fichas[$p['original']]['nota'] ?: $p['original'],
    array_map(static fn ($n) => $fichas[$n], [$p['original'], ...$p['copias']]),
], $parejas);
if ($sueltos) {
    $grupos[] = ['Sin pareja', array_values($sueltos)];
}

// Como en WhatsApp: doble check verde, todo en dos discos; uno verde, solo falta lo que no preocupa; uno gris, queda por copiar.
$check = static function (array $d): string {
    [$icono, $clase, $texto] = match (true) {
        ! isset($d['id']) || $d['solo_archivos'] > 0 => ['check2', 'gris', 'Queda algo por copiar'],
        ! empty($d['asumido'])                       => ['check2', 'verde', 'Solo falta lo que no preocupa'],
        default                                      => ['check2-all', 'verde', 'Todo está en dos discos'],
    };

    return '<i class="bi bi-' . $icono . ' fj-check fj-' . $clase . '" role="img" aria-label="' . $texto . '" title="' . $texto . '"></i>';
};
$ficha = static function (array $d, string $papel) use ($tam, $num, $colores, $check): string {
    $censado = isset($d['id']);
    $usado   = $censado ? max(0, $d['capacidad'] - $d['libre']) : 0;
    $pc      = $d['capacidad'] ? round(100 * $usado / $d['capacidad']) : 0;
    ob_start(); ?>
    <<?= $censado ? 'a href="#arbol" data-abrir="' . (int) $d['id'] . '"' : 'div' ?> class="fj-disco <?= strtolower($papel) ?><?= $censado ? '' : ' falta' ?>">
        <span class="fj-disco-cab"><?php if ($papel): ?><span class="fj-papel"><i class="bi bi-<?= $papel === 'Original' ? 'star-fill' : 'copy' ?>"></i><?= $papel ?></span><?php endif; ?><b><?= esc($d['nombre']) ?> <?= $check($d) ?></b></span>
        <?php if ($censado): ?>
        <i class="fj-barra tipos" role="img" aria-label="<?= $pc ?> % ocupado">
            <?php foreach ($colores as $tipo => $clase): if (! empty($d['tipos'][$tipo]) && $d['capacidad']): ?><i class="<?= $clase ?>" title="<?= $tipo ?>: <?= $tam($d['tipos'][$tipo][1]) ?>" style="width: <?= round(100 * $d['tipos'][$tipo][1] / $d['capacidad'], 2) ?>%"></i><?php endif; endforeach; ?>
        </i>
        <span class="fj-uso"><span><?= $tam($usado) ?> de <?= $tam($d['capacidad']) ?></span><span class="<?= $pc >= 95 ? 'lleno' : '' ?>"><?= $pc ?> %</span></span>
        <?php if (! empty($d['silo'])): ?><small class="t2">También es de Silo: <?= $num($d['silo']) ?> carpetas suyas</small><?php endif; ?>
        <?php if (! $papel && $d['nota']): ?><small class="t2"><?= esc($d['nota']) ?></small><?php endif; ?>
        <?php if ($d['mismo_aparato']): ?><small class="fj-ojo">Es el mismo aparato que <?= esc(implode(', ', $d['mismo_aparato'])) ?></small><?php endif; ?>
        <?php if ($d['ilegibles']): ?><small class="fj-ojo"><?= $num($d['ilegibles']) ?> sin poder leer</small><?php endif; ?>
        <small class="t3"><?= $d['etiqueta'] !== $d['nombre'] ? 'En Windows: ' . esc($d['etiqueta']) . ' · ' : '' ?>censado el <?= date('d/m/Y', strtotime($d['censado_en'])) ?></small>
        <?php else: ?><small class="t2"><?= $tam($d['capacidad']) ?> · sin censar. Conéctalo y escribe <code>forja</code>.</small><?php endif; ?>
    </<?= $censado ? 'a' : 'div' ?>>
    <?php return ob_get_clean();
};
?>
<div class="fv sv fj">
    <div class="sv-cab">
        <div class="fv-top"><nav class="fv-crumbs" aria-label="Dónde estás"><span class="t1" aria-current="page">Forja</span></nav>
            <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('forja/ayuda') ?>"><i class="bi bi-question-circle"></i>Ayuda</a></div></div>
        <div class="sv-titular">
            <h1>Forja</h1>
            <?php if ($censo): ?><p class="t2"><?= count($discos) ?> <?= count($discos) === 1 ? 'disco censado' : 'discos censados' ?><?= $sinCensar ? ', faltan ' . count($sinCensar) : '' ?> · actualizado el <?= date('d/m/Y \a \l\a\s H:i', strtotime($censo['creado_en'])) ?></p><?php endif; ?>
        </div>
    </div>

<?php if (! $censo): ?>
    <div class="sv-panel sv-vacio"><i class="bi bi-device-hdd"></i>Todavía no ha llegado ningún censo. Conecta un disco y escribe <code>forja</code> en la terminal.</div>
<?php else: ?>

    <section class="sv-panel fj-vitrina" aria-labelledby="t-vitrina">
        <div class="fj-filas-cab"><h2 id="t-vitrina"><?= count($vitrina) ?> discos, <?= $teras(array_sum(array_column($vitrina, 'capacidad'))) ?> <span>(<?= implode(', ', $reparto) ?>)</span></h2>
            <p class="fj-leyenda"><span class="original"><i class="bi bi-star-fill"></i>Original</span><span><i class="bi bi-copy"></i>Copia</span><span class="suelto"><i class="bi bi-circle-fill"></i>Sin pareja</span></p></div>
        <div class="fj-grupos">
        <?php foreach ($grupos as [$titulo, $suyos]): ?>
        <div class="fj-grupo" style="--n: <?= count($suyos) ?>"><h3><?= esc($titulo) ?></h3><ul>
        <?php foreach ($suyos as $d): $papel = $papeles[$d['nombre']] ?? 'suelto'; $censado = isset($d['id']); ?>
            <li class="<?= $papel ?><?= $censado ? '' : ' falta' ?>">
                <<?= $censado ? 'a href="#arbol" data-abrir="' . (int) $d['id'] . '"' : 'div' ?> class="fj-trofeo">
                    <i class="bi bi-device-<?= ($d['medio'] ?? 'HDD') === 'SSD' ? 'ssd' : 'hdd' ?><?= $papel === 'copia' ? '' : '-fill' ?>" aria-hidden="true"></i>
                    <strong><?= $teras($d['capacidad']) ?></strong>
                    <?php if ($censado): $usado = max(0, $d['capacidad'] - $d['libre']); $pc = $d['capacidad'] ? min(100, round(100 * $usado / $d['capacidad'])) : 0; ?>
                    <span class="fj-ocupado"><?= $tam($usado) ?> · <?= $pc ?> %</span>
                    <span class="fj-nivel" role="img" aria-label="<?= $pc ?> % ocupado"><i style="width: <?= $pc ?>%; background: hsl(<?= round(145 - 1.37 * $pc) ?> 62% 52%)"></i></span>
                    <?php endif; ?>
                    <b><?= esc($d['nombre']) ?> <?= $check($d) ?></b>
                    <small><?php if ($papel !== 'suelto'): ?><i class="bi bi-<?= $papel === 'original' ? 'star-fill' : 'copy' ?>"></i><?= ucfirst($papel) ?><?php else: ?><?= ($d['medio'] ?? '') === 'SSD' ? 'SSD' : 'Sin pareja' ?><?php endif; ?><?= $censado ? '' : ' · sin censar' ?></small>
                </<?= $censado ? 'a' : 'div' ?>>
            </li>
        <?php endforeach; ?>
        </ul></div>
        <?php endforeach; ?>
        </div>
        <p class="fj-leyenda fj-checks"><span><i class="bi bi-check2-all fj-verde"></i>Todo en dos discos</span><span><i class="bi bi-check2 fj-verde"></i>Solo falta lo que no preocupa</span><span><i class="bi bi-check2 fj-gris"></i>Queda algo por copiar</span></p>
    </section>

    <section class="fj-seccion" aria-labelledby="t-discos">
        <div class="fj-filas-cab"><h2 id="t-discos">Quién es copia de quién</h2>
            <p class="fj-leyenda"><?php foreach ($colores as $tipo => $clase): ?><span><i class="fj-punto <?= $clase ?>"></i><?= $tipo ?></span><?php endforeach; ?></p></div>
        <?php foreach ($parejas as $p):
            $original = $fichas[$p['original']];
            [$clase, $icono, $texto] = match (true) {
                ! $p['copias']                => ['mal', 'exclamation-circle', 'Sin copia'],
                (bool) $p['sin_censar']       => ['nada', 'question-circle', 'Falta censar ' . $lista($p['sin_censar'])],
                ! empty($original['solo_archivos']) => ['mal', 'exclamation-circle', 'Por copiar: ' . $num($original['solo_archivos']) . ' archivos, ' . $tam($original['solo_bytes'])],
                $p['falta']['archivos'] > 0   => ['calma', 'info-circle', 'Nada por copiar'],
                default                       => ['ok', 'check2-circle', 'Copia completa'],
            }; ?>
        <article class="sv-panel fj-fila">
            <header><h3><?= esc($original['nota'] ?: $p['original']) ?></h3><span class="fj-estado <?= $clase ?>"><i class="bi bi-<?= $icono ?>"></i><?= esc($texto) ?><?php if ($clase === 'calma'): ?><small class="t2"> · a esta copia le faltan <?= $num($p['falta']['archivos']) ?> archivos, pero están en otro disco o no preocupan</small><?php endif; ?></span></header>
            <div class="fj-pareja">
                <?= $ficha($original, 'Original') ?>
                <i class="bi bi-arrow-right fj-hacia" aria-hidden="true"></i>
                <div class="fj-copias">
                    <?php foreach ($p['copias'] as $c): ?><?= $ficha($fichas[$c], 'Copia') ?><?php endforeach; ?>
                    <?php if (! $p['copias']): ?><p class="fj-hueco">No hay ninguna copia apuntada.</p><?php endif; ?>
                </div>
            </div>
            <?php foreach (['falta' => 'Qué le falta a la copia', 'sobra' => 'Qué hay en la copia y no en el original'] as $k => $t):
                if (empty($p[$k]['archivos'])) { continue; } ?>
                <details><summary><?= $t ?> · <?= $num($p[$k]['archivos']) ?> archivos, <?= $tam($p[$k]['bytes']) ?></summary>
                    <ul><?php foreach ($p[$k]['carpetas'] as [$c, $n, $b]): ?><li><span><?= esc($c === '' ? '(sueltos)' : $c) ?></span><small><?= $tam($b) ?></small></li><?php endforeach; ?></ul>
                </details>
            <?php endforeach; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($sueltos): ?>
        <article class="sv-panel fj-fila">
            <header><h3>Sin pareja</h3><span class="t2">No son original ni copia de otro disco</span></header>
            <div class="fj-copias"><?php foreach ($sueltos as $d): ?><?= $ficha($d, '') ?><?php endforeach; ?></div>
        </article>
        <?php endif; ?>
    </section>

    <section class="sv-panel fj-arbol" id="arbol" data-url="<?= site_url('forja/carpetas') ?>" data-silo="<?= site_url('silo') ?>"
        data-discos="<?= esc(json_encode(array_map(static fn ($d) => ['id' => $d['id'], 'nombre' => $d['nombre'], 'silo' => $d['silo'] ?? 0], array_values($discos)), JSON_UNESCAPED_UNICODE), 'attr') ?>">
        <div class="fj-mandos">
            <div class="fj-buscar" role="search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input class="fv-input" type="search" placeholder="Busca una carpeta: Jeno, danza, 2013…" aria-label="Buscar carpeta en todos los discos" autocomplete="off">
            </div>
            <div class="sv-chips">
                <button type="button" class="sv-chip" data-solo aria-pressed="false"><i class="bi bi-folder-fill fj-roja"></i> Solo sin copia</button>
                <button type="button" class="sv-chip" data-orden aria-label="Cambiar el orden"></button>
            </div>
        </div>
        <p class="fj-leyenda">
            <span><i class="bi bi-folder-fill fj-roja"></i>Tiene algo sin copia</span>
            <span><i class="bi bi-folder-minus fj-azul"></i>En un solo disco, pero no preocupa</span>
            <span><i class="bi bi-folder-check fj-verde"></i>Todo está en otro disco</span>
            <span><i class="bi bi-folder fj-gris"></i>Sin fotos, vídeo ni audio</span>
        </p>
        <div class="fj-ramas" aria-live="polite"><p class="sv-nota">Cargando carpetas…</p></div>
        <p class="sv-nota">Se compara entre los discos censados<?= $sinCensar ? '; faltan ' . count($sinCensar) . ', así que alguna roja puede tener copia en ellos' : '' ?>. Lo que esté en Silo no cuenta como copia.</p>
    </section>

    <section class="sv-panel">
            <h2>Por copiar</h2>
            <p class="sv-nota">Fotos, vídeo, audio y catálogos que no se han visto en otro disco<?= $sinCensar ? '. Bajará según censes los que faltan' : '' ?>.</p>
            <?php if (! $soloAqui): ?><p class="fj-bien"><i class="bi bi-check2-circle"></i>No queda nada por copiar.</p><?php endif; ?>
            <ul class="fj-solo">
            <?php foreach ($soloAqui as $d): ?>
                <li><a href="#arbol" data-abrir="<?= (int) $d['id'] ?>" data-rojas>
                    <span><b><?= esc($d['nombre']) ?></b><em><?= $tam($d['solo_bytes']) ?></em></span>
                    <i class="fj-barra"><i style="width: <?= max(1, round(100 * $d['solo_bytes'] / $maxSolo)) ?>%"></i></i>
                    <small><?= $num($d['solo_archivos']) ?> <?= (int) $d['solo_archivos'] === 1 ? 'archivo' : 'archivos' ?></small>
                </a></li>
            <?php endforeach; ?>
            </ul>
            <?php $tranquilos = array_filter($discos, static fn ($d) => ! empty($d['asumido'])); if ($tranquilos): ?>
            <div class="fj-calma"><h3><i class="bi bi-info-circle"></i>En un solo disco, pero no preocupa</h3>
                <ul><?php foreach ($tranquilos as $d): foreach ($d['asumido'] as $motivo => [$n, $b]): ?><li><span><b><?= esc($d['nombre']) ?></b> · <?= esc($motivo) ?></span><em><?= $tam($b) ?></em></li><?php endforeach; endforeach; ?></ul>
            </div>
            <?php endif; ?>
    </section>

<?php if (! empty($originales['tipos'])):
    $clases  = ['RAW de foto' => ['raw', 'camera'], 'Vídeo' => ['video', 'film'], 'TIFF y Photoshop' => ['tiff', 'layers'], 'JPG' => ['foto', 'image'],
        'Audio' => ['audio', 'music-note-beamed'], 'Catálogos y proyectos' => ['cat', 'journal-album'], 'Otros' => ['otros', 'file-earmark']];
    $totalO  = max(1, array_sum(array_column($originales['tipos'], 1)));
    $porc    = static fn ($b): string => $b / $totalO >= .01 ? round(100 * $b / $totalO) . ' %' : 'menos del 1 %'; ?>
    <section class="sv-panel fj-reparto" aria-labelledby="t-reparto">
        <div class="fj-filas-cab"><h2 id="t-reparto">Qué hay en los originales <span><?= $tam($totalO) ?></span></h2></div>
        <i class="fj-barra" aria-hidden="true"><?php foreach ($clases as $tipo => [$clase]): if (! empty($originales['tipos'][$tipo])): ?><i class="<?= $clase ?>" style="width: <?= round(100 * $originales['tipos'][$tipo][1] / $totalO, 2) ?>%"></i><?php endif; endforeach; ?></i>
        <ul>
        <?php foreach ($clases as $tipo => [$clase, $icono]): [$n, $b] = $originales['tipos'][$tipo] ?? [0, 0]; ?>
            <li class="t-<?= $clase ?>"><i class="bi bi-<?= $icono ?>" aria-hidden="true"></i><span><?= $tipo ?></span><strong><?= $b ? $tam($b) : 'Nada' ?></strong><small><?= $b ? $porc($b) . ' · ' . $num($n) . ' archivos' : '' ?></small></li>
        <?php endforeach; ?>
        </ul>
        <p class="sv-nota">Solo los discos originales, sin copias ni los que no tienen pareja.<?= ! empty($originales['repetido']) ? ' Hay otros ' . $tam($originales['repetido']) . ' repetidos entre ellos o dentro de un mismo disco, que no se suman.' : '' ?></p>
    </section>
<?php endif; ?>
<?php endif; ?>
</div>
<?php if ($censo): ?><script src="<?= base_url('assets/js/forja-arbol.js') . '?v=' . @filemtime(FCPATH . 'assets/js/forja-arbol.js') ?>"></script><?php endif; ?>
<?= $this->endSection() ?>
