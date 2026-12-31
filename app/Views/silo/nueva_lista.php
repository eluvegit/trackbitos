<?= $this->extend('layouts/default') ?>
<?= $this->section('content') ?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Geist+Mono:wght@400;500;600&display=swap">
<?php foreach (['ficha-variante.css', 'silo-suave.css'] as $h): ?>
<link rel="stylesheet" href="<?= base_url('assets/css/' . $h) . '?v=' . @filemtime(FCPATH . 'assets/css/' . $h) ?>">
<?php endforeach; ?>
<?php
/**
 * ID reservado: el nombre ya completo y el comando que mete la sesión en el
 * Maestro. Si ya está en el catálogo, lo que puede quedar por ejecutar.
 *
 * @var array $reserva SiloIdService::reserva()
 */
$id     = $reserva['id_negocio'];
$d      = $reserva['datos'];
$dentro = $reserva['pieza_id'] !== null;
$origen = $d['origen'] ?? '';

$campos = [
    'Tipo'   => $d['categoria'] ?? '',
    'Qué es' => ($d['tema'] ?? '') . (empty($d['contenido']) ? '' : ' (' . implode(' + ', $d['contenido']) . ')'),
    'Dónde'  => $d['lugar'] ?? '',
    'Quién'  => $d['personas'] ?? '',
];
while (end($campos) === '') {
    array_pop($campos);
}
$letras = static function (string $texto): string {
    $h = '';
    foreach (explode(' ', $texto) as $palabra) {
        $h .= '<span>' . implode('', array_map(static fn ($c) => '<i>' . esc($c) . '</i>', mb_str_split($palabra))) . '</span>';
    }

    return '<span class="sv-letras">' . $h . '</span>';
};
$comando = static fn (string $c): string => '<div class="sv-comando"><code>' . esc($c) . '</code>'
    . '<button type="button" class="fv-btn fv-btn-pri" data-copiar="' . esc($c, 'attr') . '"><i class="bi bi-clipboard"></i><span>Copiar</span></button></div>';
?>
<div class="fv sv">
    <div class="sv-cab">
        <div class="fv-top">
            <nav class="fv-crumbs">
                <a href="<?= site_url('silo') ?>">Silo</a><i class="bi bi-chevron-right"></i>
                <a href="<?= site_url('silo/ids') ?>">Preparadas</a><i class="bi bi-chevron-right"></i>
                <span class="t1"><?= esc($id) ?></span>
            </nav>
            <div class="fv-acciones"><a class="fv-gbtn" href="<?= site_url('silo/ayuda/sesion') ?>"><i class="bi bi-question-circle"></i>Ayuda</a></div>
        </div>
        <h1><?= $dentro ? 'Ya está en el catálogo' : 'ID reservado' ?></h1>
    </div>

    <div class="sv-lado sv-ficha">
        <div class="sv-ahorcado" role="img" aria-label="<?= esc($reserva['nombre'], 'attr') ?>">
            <span class="sv-hueco lleno fijo"><?= $letras($id) ?><small>ID</small></span>
            <span class="sv-hueco lleno"><?= $letras(explode(' ', $reserva['nombre'])[1] ?? '') ?><small>Cuándo</small></span>
            <?php foreach ($campos as $t => $v): ?>
                <?php if ($t !== 'Tipo'): ?><span class="sv-coma">,</span><?php endif; ?>
                <?php if ($v !== ''): ?><span class="sv-hueco lleno"><?= $letras($v) ?><small><?= $t ?></small></span><?php endif; ?>
            <?php endforeach; ?>
        </div>
        <div class="sv-pie">
            <?php if ($dentro): ?>
                <a class="fv-btn" href="<?= site_url('silo/nueva') ?>"><i class="bi bi-plus-lg"></i>Preparar otra</a>
                <a class="fv-btn fv-btn-pri" href="<?= site_url('silo/' . $reserva['pieza_id']) ?>">Ver la sesión</a>
            <?php else: ?>
                <form method="post" action="<?= site_url('silo/nueva/' . $id . '/anular') ?>" onsubmit="return confirm('¿Anular la reserva del <?= esc($id, 'js') ?>?')">
                    <?= csrf_field() ?><button class="fv-btn fv-btn-peligro"><i class="bi bi-x-lg"></i>Anular</button>
                </form>
                <a class="fv-btn" href="<?= site_url('silo/nueva/' . $id . '/corregir') ?>"><i class="bi bi-pencil"></i>Corregir</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($dentro): ?>
        <div class="sv-campos dos">
            <section class="sv-panel">
                <h2><i class="bi bi-cloud-arrow-up"></i>Verla en la web</h2>
                <p class="sv-nota">Solo si dijiste que no cuando el comando te preguntó.</p>
                <?= $comando('silo --web subir') ?>
            </section>
            <section class="sv-panel">
                <h2><i class="bi bi-usb-drive"></i>Llevarla a los USB</h2>
                <p class="sv-nota">No borres la del otro disco hasta que diga que todas las copias están al día.</p>
                <?= $comando('silo --copiar') ?>
            </section>
        </div>
    <?php else: ?>
        <div class="sv-campos">
            <section class="sv-panel">
                <h2><i class="bi bi-hdd"></i>1. Conecta los discos</h2>
                <p class="sv-nota">El Maestro, en <b>J:</b>, y el disco donde está la sesión.</p>
                <?php if ($origen !== ''): ?>
                    <div class="sv-ruta"><small>La cogerá de</small><span class="fv-mono"><?= esc($origen) ?></span></div>
                <?php else: ?>
                    <p class="sv-nota">No has puesto en qué carpeta está: el comando te la pedirá.</p>
                <?php endif; ?>
            </section>
            <section class="sv-panel destaca">
                <h2><i class="bi bi-terminal"></i>2. Pega esto en PowerShell</h2>
                <p class="sv-nota">En cualquier carpeta. Si se corta, repítelo y sigue por donde iba.</p>
                <?= $comando('silo --nueva ' . $id) ?>
            </section>
            <section class="sv-panel">
                <h2><i class="bi bi-chat-dots"></i>3. Contesta a lo que pregunte</h2>
                <p class="sv-nota">Copia la carpeta al Maestro, comprueba que ha llegado igual, le pone este nombre y la mete en el catálogo. Al final pregunta si la sube a la web y si la copia a los USB.</p>
                <p class="sv-nota">El original no se toca.</p>
            </section>
        </div>
    <?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-copiar]').forEach(b => b.addEventListener('click', async () => {
    const t = b.lastElementChild;
    try {
        await navigator.clipboard.writeText(b.dataset.copiar);
        t.textContent = 'Copiado';
        setTimeout(() => { t.textContent = 'Copiar'; }, 1500);
    } catch (e) {
        getSelection().selectAllChildren(b.previousElementSibling);   // sin permiso: queda seleccionado para Ctrl+C
    }
}));
</script>
<?= $this->endSection() ?>
