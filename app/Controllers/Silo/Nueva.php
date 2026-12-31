<?php

namespace App\Controllers\Silo;

use App\Controllers\BaseController;
use App\Models\SiloVocabularioModel;
use App\Services\SiloIdService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Preparar una sesión paso a paso: reserva el ID y el nombre de carpeta, y
 * el agente (`silo --nueva ID`) la copia al Maestro con ellos. También la
 * lista de ID que no tienen carpeta.
 */
class Nueva extends BaseController
{
    private SiloIdService $ids;

    public function __construct()
    {
        helper('silo');
        $this->ids = new SiloIdService();
        if (! $this->ids->listo()) {
            throw PageNotFoundException::forPageNotFound('Falta ejecutar «php spark migrate».');
        }
    }

    public function index(?string $id = null)
    {
        $reserva = $id !== null ? $this->pendiente($id) : null;

        return $this->formulario($reserva, $reserva['datos'] ?? [], []);
    }

    public function guardar(?string $id = null)
    {
        $reserva = $id !== null ? $this->pendiente($id) : null;
        $r       = $this->ids->montar($this->request->getPost());
        if ($r['errores']) {
            return $this->formulario($reserva, $r['datos'], $r['errores']);
        }

        if ($reserva) {
            $this->ids->corregirReserva($reserva, $r['nombre'], $r['datos']);
        } else {
            $id = $this->ids->reservar($r['nombre'], $r['datos']);
        }

        return redirect()->to(site_url('silo/nueva/' . $id));
    }

    public function ver(string $id)
    {
        return view('silo/nueva_lista', ['reserva' => $this->reserva($id)]);
    }

    public function anular(string $id)
    {
        $this->ids->anularReserva($this->pendiente($id));

        return redirect()->to(site_url('silo/ids'))->with('success', "Reserva {$id} anulada.");
    }

    public function ids()
    {
        return view('silo/ids', ['huecos' => $this->ids->huecos(), 'reservadas' => $this->ids->reservadas()]);
    }

    public function explicar(string $id)
    {
        $ok = $this->ids->explicar($id, (string) $this->request->getPost('motivo'));

        return redirect()->to(site_url('silo/ids'))->with($ok ? 'success' : 'error', $ok ? "Motivo del {$id} guardado." : "El {$id} ya no está en la lista.");
    }

    private function reserva(string $id): array
    {
        return $this->ids->reserva($id) ?? throw PageNotFoundException::forPageNotFound('Ese ID no está reservado.');
    }

    /** Reserva que aún se puede tocar: después manda el nombre de la carpeta. */
    private function pendiente(string $id): array
    {
        $r = $this->reserva($id);
        if ($r['pieza_id'] !== null) {
            throw PageNotFoundException::forPageNotFound('Esa sesión ya está en el catálogo.');
        }

        return $r;
    }

    private function formulario(?array $reserva, array $datos, array $errores)
    {
        $vocabulario = new SiloVocabularioModel();
        $usados      = [];
        foreach (['categoria', 'tema', 'lugar', 'persona'] as $tipo) {
            $lista = array_filter($vocabulario->porTipoConUsos($tipo), static fn ($v) => $v['usos'] > 0);
            usort($lista, static fn ($a, $b) => $b['usos'] <=> $a['usos']);
            $usados[$tipo] = array_column($lista, 'nombre');
        }
        // Los temas se guardan con su «(Fotos)» al final, pero aquí eso se
        // marca aparte: se sugieren sin ello y sin repetir.
        $temas = [];
        foreach ($usados['tema'] as $t) {
            $t = silo_nombre_sin_contenido($t);
            $temas[mb_strtolower($t)] ??= $t;
        }
        $usados['tema'] = array_values(array_filter($temas));

        return view('silo/nueva', [
            'reserva' => $reserva, 'datos' => $datos, 'errores' => $errores, 'usados' => $usados,
            'id'      => $reserva['id_negocio'] ?? $this->ids->siguiente(),
        ]);
    }
}
