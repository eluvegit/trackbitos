<?php

namespace App\Controllers\Forja;

use App\Controllers\BaseController;

/** Forja: dónde están los brutos. De momento solo enseña el censo de discos (docs/forja-plan.md). */
class Web extends BaseController
{
    public function index()
    {
        helper('silo');
        $censo = db_connect()->table('forja_censos')->where('completo', 1)->orderBy('id', 'DESC')->get(1)->getRowArray();
        $datos = $censo ? (array) json_decode($censo['datos'], true) : [];
        $discos = array_column($datos['discos'] ?? [], null, 'id');

        $nombres   = array_column($discos, 'nombre');
        $sinCensar = array_values(array_filter($datos['etiquetas'] ?? [], static fn ($e) => ! in_array($e['nombre'], $nombres, true)));

        return view('forja/index', [
            'censo'     => $censo,
            'discos'    => $discos,
            'parejas'   => $datos['parejas'] ?? [],
            'sinCensar' => $sinCensar,
            'originales' => $datos['originales'] ?? null,
        ]);
    }

    /** Filas del último censo para el árbol, que se monta en el navegador: [disco, ruta, archivos, bytes, material, solo_archivos, solo_bytes, otros, asumido_bytes]. */
    public function carpetas()
    {
        $filas = db_connect()->table('forja_carpetas c')
            ->select('c.disco_id, c.ruta, c.archivos, c.bytes, c.material, c.solo_archivos, c.solo_bytes, c.otros, c.asumido_bytes')
            ->join('forja_censos s', 's.id = c.censo_id')->where('s.completo', 1)->orderBy('c.id')->get()->getResultArray();

        return $this->response->setJSON(array_map(static fn ($f) => [
            (int) $f['disco_id'], $f['ruta'], (int) $f['archivos'], (int) $f['bytes'],
            (int) $f['material'], (int) $f['solo_archivos'], (int) $f['solo_bytes'], $f['otros'], (int) $f['asumido_bytes'],
        ], $filas));
    }

    public function ayuda()
    {
        return view('forja/ayuda', ['siguiente' => $this->siguienteRw(date('y'))]);
    }

    /** Primer número libre del año (RW270001), contando también las PRAW antiguas. Solo sabe de lo censado. */
    private function siguienteRw(string $anio): string
    {
        $rutas = db_connect()->table('forja_carpetas c')->select('c.ruta')->join('forja_censos s', 's.id = c.censo_id')
            ->where('s.completo', 1)->like('c.ruta', 'RW' . $anio)->get()->getResultArray();
        $rutas = [...$rutas, ...db_connect()->table('forja_carpetas c')->select('c.ruta')->join('forja_censos s', 's.id = c.censo_id')
            ->where('s.completo', 1)->like('c.ruta', 'PRAW' . $anio)->get()->getResultArray()];
        $max = 0;
        foreach ($rutas as $r) {
            if (preg_match_all('/(?:^|\\\\)(?:RW|PRAW)' . $anio . '(\d{4})\b/', $r['ruta'], $m)) {
                $max = max($max, ...array_map('intval', $m[1]));
            }
        }

        return sprintf('RW%s%04d', $anio, $max + 1);
    }
}
