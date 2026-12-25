<?php $id = (int) $salida['id']; ?>
<div class="modal fade" id="modalDatosAlbaran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="<?= site_url('piezas/salidas/' . $id . '/actualizar') ?>" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-pencil"></i> Datos del albarán <span class="fw-normal">#<?= $id ?></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label"><?= $foto ? 'Cambiar foto' : 'Añadir foto' ?></label>
                    <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" class="form-control">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label">Quién / adónde</label>
                        <select name="destino_id" class="form-select">
                            <?php foreach ($destinos as $did => $nombre): ?>
                                <option value="<?= (int) $did ?>"<?= (int) $salida['destino_id'] === (int) $did ? ' selected' : '' ?>><?= esc($nombre) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-5">
                        <label class="form-label">Fecha</label>
                        <input type="date" name="fecha" value="<?= esc($salida['fecha'], 'attr') ?>" class="form-control">
                    </div>
                </div>
                <div>
                    <label class="form-label">Nota</label>
                    <input type="text" name="nota" maxlength="500" value="<?= esc((string) $salida['nota'], 'attr') ?>" class="form-control" autocomplete="off">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar datos</button>
            </div>
        </form>
    </div>
</div>
