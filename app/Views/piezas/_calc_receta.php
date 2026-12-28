<?php
/**
 * El tiempo con la receta de una resina, dentro del modal de la calculadora.
 * Va aparte (script en _nav, piezas-calc-receta.js) porque el modal está escrito en tres
 * vistas; solo comparte con ellas los campos calcCapas y calcFin.
 */
use App\Models\PiezaPlacaModel;
use App\Models\PiezaResinaModel;
use App\Services\PiezaReceta;

$ultima  = (new PiezaPlacaModel())->select('resina_id')->where('resina_id IS NOT NULL')
    ->orderBy('creado_en', 'DESC')->orderBy('id', 'DESC')->first();
$actual  = (int) ($ultima['resina_id'] ?? 0);
$resinas = array_filter((new PiezaResinaModel())->paraSelector($actual ?: null), static fn ($r) => $r['exp_capa'] !== null);
?>
<div class="mt-3" id="calcReceta" data-modelo="<?= esc(json_encode((new PiezaReceta())->modelo()), 'attr') ?>">
    <label class="small fw-semibold mb-1" for="calcResina">Con la receta de la resina <span class="text-muted fw-normal">(solo impresión)</span></label>
    <?php if ($resinas === []): ?>
        <p class="small text-muted mb-0">Ninguna resina tiene receta: ponla en <a href="<?= site_url('piezas/resinas') ?>">Resinas</a>.</p>
    <?php else: ?>
        <select id="calcResina" class="form-select form-select-sm">
            <?php foreach ($resinas as $r): ?>
                <option value="<?= (int) $r['id'] ?>" data-receta="<?= esc(json_encode(PiezaReceta::de($r)), 'attr') ?>" <?= (int) $r['id'] === $actual ? 'selected' : '' ?>><?= esc($r['nombre']) ?></option>
            <?php endforeach ?>
        </select>
        <?php foreach (PiezaPlacaModel::IMPRESORAS as $imp): ?>
            <div class="d-flex justify-content-between align-items-baseline mt-1" data-calc-maquina="<?= $imp ?>">
                <span class="small text-muted"><b><?= $imp ?></b> <span data-detalle></span></span>
                <span class="text-end text-nowrap ms-2"><span class="fw-bold" data-total-receta></span>
                    <span class="small text-primary d-block" data-inicio-receta></span></span>
            </div>
        <?php endforeach ?>
    <?php endif ?>
</div>
