<?php

namespace App\Controllers\Piezas;

use App\Controllers\BaseController;
use App\Models\PiezaEstucheModel;
use App\Models\PiezaHuecoModel;
use App\Services\PiezaInventario;
use App\Services\PiezaUltimas;

/**
 * Pantalla «Últimas impresas»: repartir lo que acaba de salir de las placas.
 * Todas las acciones van por fetch() y devuelven el estado entero, para
 * repintar sin recargar. Ver App\Services\PiezaUltimas.
 */
class UltimasController extends BaseController
{
    protected $helpers = ['url', 'form', 'piezas_imagenes'];

    private const DESTINOS = ['hueco', 'pedido', 'impresas'];

    private PiezaUltimas $ultimas;

    public function __construct()
    {
        $this->ultimas = new PiezaUltimas();
    }

    public function index()
    {
        $ocupados = (new PiezaInventario())->huecosOcupados();
        $modelo   = new PiezaHuecoModel();
        $huecos   = [];
        foreach ((new PiezaEstucheModel())->ordenados() as $e) {
            foreach ($modelo->deEstuche((int) $e['id']) as $h) {
                $id          = (int) $h['id'];
                $huecos[$id] = PiezaHuecoModel::codigoCompleto($e, $h) . (isset($ocupados[$id]) ? '' : ' (libre)');
            }
        }

        return view('piezas/ubicaciones/ultimas', ['estado' => $this->ultimas->estado(), 'huecos' => $huecos]);
    }

    public function mover()
    {
        return $this->hacer(function (): array {
            return $this->ultimas->mover(
                $this->entero('linea'),
                $this->entero('variante_id'),
                $this->destino(),
                $this->entero('cantidad'),
                $this->entero('hueco_id') ?: null
            );
        });
    }

    public function mal()
    {
        return $this->hacer(fn (): array => $this->ultimas->salioMal($this->entero('linea'), $this->entero('variante_id')));
    }

    public function resto()
    {
        return $this->hacer(fn (): array => $this->ultimas->resto($this->entero('placa'), $this->destino()));
    }

    public function recoger(int $placaId)
    {
        return $this->hacer(fn (): array => $this->ultimas->recoger($placaId));
    }

    public function deshacer()
    {
        return $this->hacer(fn (): array => $this->ultimas->deshacer((array) json_decode((string) $this->request->getPost('que'), true)));
    }

    private function entero(string $campo): int
    {
        return max(0, (int) $this->request->getPost($campo));
    }

    private function destino(): string
    {
        $a = (string) $this->request->getPost('a');
        if (!in_array($a, self::DESTINOS, true)) {
            throw new \DomainException('Ese destino no existe.');
        }

        return $a;
    }

    private function hacer(callable $accion)
    {
        try {
            $r = $accion() + ['ok' => true];
        } catch (\DomainException $e) {
            $r = ['ok' => false, 'mensaje' => $e->getMessage(), 'deshacer' => []];
        }

        return $this->response->setStatusCode($r['ok'] ? 200 : 422)->setJSON($r + ['estado' => $this->ultimas->estado()]);
    }
}
