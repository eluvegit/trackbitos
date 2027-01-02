<?php

namespace App\Controllers\Forja;

use App\Controllers\BaseController;

/**
 * Recibe el resumen del censo desde forja-agente/forja.py (`forja --web`).
 * Llega en tandas; hasta el «fin» la web sigue enseñando el censo anterior.
 */
class Agente extends BaseController
{
    public function inicio()
    {
        $c = $this->cuerpo();
        if (! is_array($c['discos'] ?? null) || ! is_array($c['etiquetas'] ?? null) || ! is_array($c['parejas'] ?? null)) {
            return $this->response->setStatusCode(422)->setJSON(['error' => 'Faltan discos, etiquetas o parejas.']);
        }
        $db = db_connect();
        $db->table('forja_censos')->insert([
            'datos'     => json_encode(['discos' => $c['discos'], 'etiquetas' => $c['etiquetas'], 'parejas' => $c['parejas'], 'originales' => $c['originales'] ?? null], JSON_UNESCAPED_UNICODE),
            'creado_en' => date('Y-m-d H:i:s'),
        ]);

        return $this->response->setJSON(['censo_id' => $db->insertID()]);
    }

    public function carpetas(int $censo)
    {
        if (! $this->abierto($censo)) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Ese envío no existe o ya está cerrado.']);
        }
        $filas = [];
        foreach ((array) ($this->cuerpo()['filas'] ?? []) as $f) {
            if (! is_array($f) || count($f) !== 10) {
                return $this->response->setStatusCode(422)->setJSON(['error' => 'Fila de carpeta mal formada.']);
            }
            $filas[] = [
                'censo_id'      => $censo,
                'disco_id'      => (int) $f[0],
                'ruta'          => mb_substr((string) $f[1], 0, 1000),
                'archivos'      => (int) $f[2],
                'bytes'         => (int) $f[3],
                'material'      => (int) $f[4],
                'solo_archivos' => (int) $f[5],
                'solo_bytes'    => (int) $f[6],
                'asumido_archivos' => (int) $f[7],
                'asumido_bytes' => (int) $f[8],
                'otros'         => mb_substr((string) $f[9], 0, 500),
            ];
        }
        if ($filas) {
            db_connect()->table('forja_carpetas')->insertBatch($filas, null, 500);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function fin(int $censo)
    {
        $db = db_connect();
        if (! $this->abierto($censo)) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Ese envío no existe o ya está cerrado.']);
        }
        $hay      = $db->table('forja_carpetas')->where('censo_id', $censo)->countAllResults();
        $esperaba = (int) ($this->cuerpo()['carpetas'] ?? -1);
        if ($hay !== $esperaba) {
            return $this->response->setStatusCode(409)->setJSON(['error' => "Han llegado {$hay} carpetas de {$esperaba}."]);
        }
        $db->transStart();
        $db->table('forja_censos')->where('id', $censo)->update(['completo' => 1]);
        $db->table('forja_carpetas')->where('censo_id <', $censo)->delete();
        $db->table('forja_censos')->where('id <', $censo)->delete();
        $db->transComplete();

        return $this->response->setJSON(['ok' => $db->transStatus()]);
    }

    private function abierto(int $censo): bool
    {
        return db_connect()->table('forja_censos')->where(['id' => $censo, 'completo' => 0])->countAllResults() > 0;
    }

    private function cuerpo(): array
    {
        $c = json_decode((string) $this->request->getBody(), true);

        return is_array($c) ? $c : [];
    }
}
