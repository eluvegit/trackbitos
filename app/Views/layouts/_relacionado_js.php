<?php
if (! logged_in() || ! in_groups('admin')) {
    return;
}
$v = static fn (string $f) => base_url('assets/' . $f) . '?v=' . (int) @filemtime(FCPATH . 'assets/' . $f);
?>
<link rel="stylesheet" href="<?= $v('css/relacionado.css') ?>">
<script src="<?= $v('js/relacionado.js') ?>" data-url="<?= site_url('relacionado') ?>"></script>
