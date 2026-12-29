<?php

namespace App\Services;

use App\Models\PiezaRenderModel;
use RuntimeException;
use Throwable;

class PiezaRenders
{
    private const MAX_BYTES_JPG = 5 * 1024 * 1024;
    private const MAX_LADO_JPG  = 4096;

    private PiezaRenderModel $renderModel;
    private PiezaAlmacen $almacen;
    private PiezaImagenesPublicas $publicas;

    public function __construct()
    {
        $this->renderModel = new PiezaRenderModel();
        $this->almacen     = new PiezaAlmacen();
        $this->publicas    = new PiezaImagenesPublicas();
    }

    /** El render que se ve: el más reciente de la versión. */
    public function actualDe(int $versionId): ?array
    {
        return $this->renderModel->where('version_id', $versionId)
            ->orderBy('subida_en', 'DESC')->orderBy('id', 'DESC')->first();
    }

    public function guardar(string $temporal, string $extension, int $varianteId, ?int $versionId, ?string $notas = null): int
    {
        $id = $this->renderModel->insert([
            'variante_id' => $varianteId,
            'version_id'  => $versionId,
            'ruta_imagen' => '',
            'notas'       => $notas,
            'subida_en'   => date('Y-m-d H:i:s'),
        ], true);
        if (!$id) {
            throw new RuntimeException('No se pudo registrar el render: ' . implode(' ', $this->renderModel->errors()));
        }

        try {
            $ruta = $versionId !== null
                ? $this->almacen->rutaRender($varianteId, $versionId, $id, $extension)
                : $this->almacen->rutaRenderSuelto($varianteId, $id, $extension);
            $this->almacen->guardar($temporal, $ruta);
            $hash = $this->almacen->hash($ruta);

            $this->renderModel->update($id, [
                'ruta_imagen'  => $ruta,
                'hash_imagen'  => $hash,
                'tamano_bytes' => filesize($this->almacen->absoluta($ruta)),
            ]);
        } catch (Throwable $e) {
            $this->renderModel->delete($id);

            throw $e;
        }

        try {
            $this->publicas->publicar($this->almacen->absoluta($ruta), $hash);
        } catch (Throwable $e) {
            log_message('error', '[Piezas] no se pudieron publicar las copias de ' . $ruta . ': ' . $e->getMessage());
        }

        return (int) $id;
    }

    /** Fichero a la papelera, fila fuera. Las copias públicas van por hash: se quedan si otro render las usa. */
    public function apartar(array $render): void
    {
        $this->almacen->aPapelera($render['ruta_imagen']);

        $hash       = $render['hash_imagen'] ?? null;
        $compartida = $hash !== null && $hash !== ''
            && $this->renderModel->where('hash_imagen', $hash)->where('id !=', $render['id'])->countAllResults() > 0;
        if (!$compartida) {
            $this->publicas->retirar($hash);
        }

        $this->renderModel->delete($render['id']);
    }

    public function exigirJpg(string $ruta): void
    {
        if (filesize($ruta) > self::MAX_BYTES_JPG) {
            throw new RuntimeException('La imagen pesa más de 5 MB.', 413);
        }

        $info = @getimagesize($ruta);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) {
            throw new RuntimeException('El fichero no es un JPG.', 422);
        }
        if (max($info[0], $info[1]) > self::MAX_LADO_JPG) {
            throw new RuntimeException('La imagen mide más de ' . self::MAX_LADO_JPG . ' px de lado.', 422);
        }

        // GD abre sin quejarse un JPG cortado a medias: se mira también la marca de fin.
        $cola = (string) file_get_contents($ruta, false, null, max(0, filesize($ruta) - 1024));
        if (!str_contains($cola, "\xFF\xD9") || !@imagecreatefromjpeg($ruta)) {
            throw new RuntimeException('El JPG está dañado o incompleto.', 422);
        }
    }
}
