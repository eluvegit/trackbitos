<?php

namespace App\Controllers;

use App\Libraries\RedEnlaces;
use App\Services\EnlacesRecopilacion;
use App\Services\RedEnlacesIA;

/**
 * Enlaces › Descubre: ofrece lo guardado sin que haya que saber qué buscar.
 * Añadido sobre Enlaces; el listado, el repaso y el resto siguen en `Enlaces`.
 */
class EnlacesRed extends BaseController
{
    private RedEnlaces $red;

    public function __construct()
    {
        $this->red = new RedEnlaces();
        helper(['enlaces', 'enlaces_red']);
    }

    // --------------------------------------------------------------- pantallas

    public function index()
    {
        if (! $this->red->lista()) {
            return view('enlaces/red/sin_datos');
        }
        $vuelta  = max(0, (int) $this->request->getGet('otra'));
        $frentes = $this->red->frentes(['activo']);

        return view('enlaces/red/index', [
            'frentes' => $frentes,
            'items'   => $this->itemsDeFrentes($frentes),
            'gruposF' => $this->gruposDeFrentes($frentes),
            'sabias'  => $this->red->sabiasQue(3, $vuelta),
            'cruce'   => $this->red->cruceDelDia($vuelta),
            'vuelta'  => $vuelta,
            // Enlaces nuevos sin colocar (si el servidor no pudo al guardarlos): la página pide una tanda por detrás
            'pendientes' => env('braintogram.anthropicApiKey') ? $this->red->faltanPorColocar() + $this->red->faltanPorLeer() : 0,
        ]);
    }

    public function momento(string $clave)
    {
        if (! isset(RedEnlaces::MOMENTOS[$clave])) {
            return redirect()->to(site_url('enlaces/descubre'));
        }

        return view('enlaces/red/momento', ['clave' => $clave, 'items' => $this->red->momento($clave)]);
    }

    /** AJAX: resultados sin IA mientras se escribe. */
    public function buscar()
    {
        $q = trim((string) $this->request->getGet('q'));

        return $this->response->setBody(view('enlaces/red/_buscar', $this->red->buscar($q) + ['q' => $q]));
    }

    /** AJAX: con qué conecta un enlace (panel «Tira del hilo»). */
    public function hilo(int $id)
    {
        $hilo = $this->red->hilo($id);

        return $hilo
            ? $this->response->setBody(view('enlaces/red/_hilo', ['id' => $id, 'hilo' => $hilo]))
            : $this->response->setStatusCode(404)->setBody('');
    }

    public function temas()
    {
        return view('enlaces/red/temas', ['temas' => $this->red->temas(), 'sueltos' => count($this->red->sueltos())]);
    }

    public function tema(int $id)
    {
        $tema = $this->red->tema($id);
        if (! $tema) {
            return redirect()->to(site_url('enlaces/descubre/temas'))->with('error', 'Ese tema ya no existe.');
        }

        return view('enlaces/red/tema', ['tema' => $tema, 'grupos' => $this->red->gruposDeTema($id)]);
    }

    public function grupo(int $id)
    {
        $grupo = $this->red->grupos([$id])[$id] ?? null;
        if (! $grupo) {
            return redirect()->to(site_url('enlaces/descubre/temas'))->with('error', 'Ese grupo ya no existe.');
        }
        $this->db()->table('enlaces_grupos')->where('id', $id)->update(['abierto_at' => date('Y-m-d H:i:s')]);

        return view('enlaces/red/grupo', [
            'grupo'  => $grupo,
            'items'  => $this->red->itemsDeGrupo($id),
            'cruces' => $this->red->cruces($id, 4),
            'temas'  => $this->red->temas(),
            'grupos' => $this->red->grupos(),
        ]);
    }

    public function sueltos()
    {
        return view('enlaces/red/sueltos', [
            'items'     => $this->red->sueltos(),
            'grupos'    => $this->red->grupos(),
            'faltan'    => $this->red->faltanPorColocar(),
            'porLeer'   => $this->red->faltanPorLeer(),
            'recientes' => $this->red->recienColocados(),
            'conIA'     => (bool) env('braintogram.anthropicApiKey'),
        ]);
    }

    public function cruces()
    {
        $cruces = $this->red->cruces();

        return view('enlaces/red/cruces', ['cruces' => $cruces, 'items' => $this->itemsDeTextos(array_column($cruces, 'idea'))]);
    }

    public function frentes()
    {
        $propuestos = $this->red->frentes(['propuesto']);

        return view('enlaces/red/frentes', [
            'activos'    => $this->red->frentes(['activo', 'pausado'], "estado ASC, orden ASC, id ASC"),
            'propuestos' => $propuestos,
            'consultas'  => array_slice($this->red->frentes(['consulta'], 'id DESC'), 0, 30),
            'items'      => $this->itemsDeFrentes($propuestos),
            'perfil'     => $this->red->ajuste('perfil'),
        ]);
    }

    public function frente(int $id)
    {
        $f = $this->red->frente($id);
        if (! $f) {
            return redirect()->to(site_url('enlaces/descubre/frentes'))->with('error', 'Eso ya no existe.');
        }

        $rec  = new EnlacesRecopilacion($this->red);
        $todo = $rec->disponible() ? $rec->todo($id) : null;
        $doc  = $rec->disponible() ? $rec->documento($id) : null;

        return view('enlaces/red/frente', [
            'f' => $f, 'items' => $this->itemsDeFrentes([$f]), 'gruposF' => $this->gruposDeFrentes([$f]),
            'recopilar' => $rec->disponible(), 'todo' => $todo, 'doc' => $doc, 'nuevos' => $todo ? count($rec->nuevos($todo)) : 0,
            'todoItems' => $todo ? $this->red->items(array_keys($todo['elegidos'] ?? [])) : [],
        ]);
    }

    /** El documento del frente en Markdown (descarga). */
    public function documentoMd(int $id)
    {
        $f   = $this->red->frente($id);
        $rec = new EnlacesRecopilacion($this->red);
        $doc = $f && $rec->disponible() ? $rec->documento($id) : null;
        if (! $doc || ($doc['estado'] ?? '') !== 'hecho') {
            return redirect()->to(site_url('enlaces/descubre/frente/' . $id))->with('error', 'Todavía no hay documento.');
        }
        $nombre = trim(preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($f['titulo'])), '-') ?: 'documento';

        return $this->response->setHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . mb_substr($nombre, 0, 60) . '.md"')
            ->setBody($rec->markdown($f, $doc));
    }

    // ------------------------------------------------------------------- AJAX

    public function marca(int $itemId)
    {
        $marca = (string) $this->request->getPost('marca');
        if (! $this->red->items([$itemId])) {
            return $this->fallo('Ese enlace ya no existe.', 404);
        }
        $t = $this->db()->table('enlaces_marcas');
        if (isset(RedEnlaces::MARCAS[$marca])) {
            $t->replace(['item_id' => $itemId, 'marca' => $marca, 'updated_at' => date('Y-m-d H:i:s')]);
        } else {
            $marca = '';
            $t->where('item_id', $itemId)->delete();
        }

        return $this->response->setJSON(['ok' => true, 'marca' => $marca]);
    }

    /** Mueve (de → a), añade (de=0) o quita (a=0) un enlace de un grupo. */
    public function mover(int $itemId)
    {
        $de = (int) $this->request->getPost('de');
        $a  = (int) $this->request->getPost('a');
        if (! $this->red->items([$itemId]) || ($a && ! $this->red->grupos([$a]))) {
            return $this->fallo('El enlace o el grupo ya no existen.', 404);
        }
        $db = $this->db();
        $db->transStart();
        if ($a && $a !== $de && ! $db->table('enlaces_grupo_items')->where(['grupo_id' => $a, 'item_id' => $itemId])->countAllResults()) {
            $db->table('enlaces_grupo_items')->insert(['grupo_id' => $a, 'item_id' => $itemId, 'orden' => 999]);
        }
        if ($de && $a !== $de) {
            $db->table('enlaces_grupo_items')->where(['grupo_id' => $de, 'item_id' => $itemId])->delete();
        }
        $db->transComplete();

        return $this->response->setJSON(['ok' => true]);
    }

    public function cruceEstado(int $id)
    {
        $estado = (string) $this->request->getPost('estado');
        if (! in_array($estado, ['', 'guardado', 'descartado'], true)) {
            return $this->fallo('Estado no válido.');
        }
        $this->db()->table('enlaces_cruces')->where('id', $id)->update(['estado' => $estado]);

        return $this->response->setJSON(['ok' => true]);
    }

    public function frenteEstado(int $id)
    {
        $estado = (string) $this->request->getPost('estado');
        if (! in_array($estado, ['activo', 'pausado', 'consulta', 'descartado'], true) || ! $this->red->frente($id)) {
            return $this->fallo('No se pudo cambiar.');
        }
        $this->db()->table('enlaces_frentes')->where('id', $id)->update(['estado' => $estado, 'updated_at' => date('Y-m-d H:i:s')]);

        return $this->response->setJSON(['ok' => true]);
    }

    /** «¿Qué tienes entre manos?»: guarda la consulta, pregunta a la IA y devuelve su página. */
    public function consultar()
    {
        $texto = mb_substr(trim((string) $this->request->getPost('texto')), 0, 2000);
        if (mb_strlen($texto) < 4) {
            return $this->fallo('Cuéntame un poco más.');
        }
        session_write_close(); // que la espera no bloquee el resto de pestañas
        set_time_limit(220);
        try {
            $informe = (new RedEnlacesIA($this->red))->informe($texto);
        } catch (\RuntimeException $e) {
            return $this->fallo($e->getMessage(), 502);
        }
        $ahora = date('Y-m-d H:i:s');
        $this->db()->table('enlaces_frentes')->insert([
            'titulo' => mb_strimwidth($texto, 0, 120, '…'), 'descripcion' => $texto, 'estado' => 'consulta',
            'informe' => json_encode($informe, JSON_UNESCAPED_UNICODE), 'informe_at' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);

        return $this->response->setJSON(['url' => site_url('enlaces/descubre/frente/' . $this->db()->insertID())]);
    }

    /** Prepara o renueva el informe de un frente: sin repetir la tanda anterior, salvo lo que sirvió, que se queda. */
    public function pensar(int $id)
    {
        $f = $this->red->frente($id);
        if (! $f) {
            return $this->fallo('Eso ya no existe.', 404);
        }
        session_write_close();
        set_time_limit(220);
        $situacion = $f['titulo'] === $f['descripcion'] ? $f['titulo'] : $f['titulo'] . ".\n" . $f['descripcion'];
        if (! empty($f['propuesta']['experimento'])) {
            $situacion .= "\nPrimer experimento que quiere probar: " . $f['propuesta']['experimento'];
        }
        try {
            $informe = (new RedEnlacesIA($this->red))->informe($situacion, $f['informe'] ? RedEnlaces::idsDeFrente(['informe' => $f['informe']]) : []);
        } catch (\RuntimeException $e) {
            return $this->fallo($e->getMessage(), 502);
        }
        $previos = $f['informe']['items'] ?? [];
        $marcas  = array_column($this->red->items(array_column($previos, 'enlace')), 'marca', 'id');
        $informe['items'] = [...array_values(array_filter($previos, static fn ($x) => ($marcas[$x['enlace']] ?? '') === 'sirvio')), ...$informe['items']];
        $ahora = date('Y-m-d H:i:s');
        $this->db()->table('enlaces_frentes')->where('id', $id)
            ->update(['informe' => json_encode($informe, JSON_UNESCAPED_UNICODE), 'informe_at' => $ahora, 'updated_at' => $ahora]);

        return $this->response->setJSON(['url' => site_url('enlaces/descubre/frente/' . $id)]);
    }

    /** AJAX: coloca una tanda de enlaces sin ficha. La página la repite hasta que no queda ninguno. */
    public function colocar()
    {
        session_write_close();
        set_time_limit(220);
        // 1. Los que no tienen ni título: preguntar a la web qué son (unos 25 s como mucho por tanda)
        $leidos = 0;
        $info   = new \App\Services\EnlacesInfoService();
        $hasta  = microtime(true) + 25;
        foreach ($this->red->porLeer(12) as $url) {
            if (microtime(true) > $hasta) {
                break;
            }
            $this->db()->reconnect();
            $leidos += ($info->obtener($url)['estado'] ?? '') === 'bloqueo' ? 0 : 1;
        }
        // 2. Ficha y grupo para los que ya tienen algo que leer
        $r = [];
        if ($ids = $this->red->porColocar(12)) {
            try {
                $r = (new RedEnlacesIA($this->red))->colocar($ids);
            } catch (\RuntimeException $e) {
                return $this->fallo($e->getMessage(), 502);
            }
        }
        $sueltos = count(array_filter($r, static fn ($g) => ! $g));

        return $this->response->setJSON([
            'colocados' => count($r) - $sueltos, 'sueltos' => $sueltos, 'leidos' => $leidos,
            'quedan'    => $this->red->faltanPorColocar() + $this->red->faltanPorLeer(),
        ]);
    }

    // ------------------------------------------------------------- formularios

    public function guardarGrupo(int $id)
    {
        $nombre = mb_substr(trim((string) $this->request->getPost('nombre')), 0, 160);
        $tema   = (int) $this->request->getPost('tema_id');
        if ($nombre === '' || ! $this->red->tema($tema)) {
            return redirect()->back()->with('error', 'El grupo necesita nombre y tema.');
        }
        $this->db()->table('enlaces_grupos')->where('id', $id)->update([
            'nombre' => $nombre, 'para_que' => trim((string) $this->request->getPost('para_que')), 'tema_id' => $tema,
        ]);

        return redirect()->to(site_url('enlaces/descubre/grupo/' . $id))->with('mensaje', 'Grupo guardado.');
    }

    public function guardarFrente(int $id = 0)
    {
        $titulo = mb_substr(trim((string) $this->request->getPost('titulo')), 0, 200);
        if ($titulo === '') {
            return redirect()->back()->with('error', 'Ponle un nombre.');
        }
        $ahora = date('Y-m-d H:i:s');
        $datos = ['titulo' => $titulo, 'descripcion' => trim((string) $this->request->getPost('descripcion')), 'updated_at' => $ahora];
        $t     = $this->db()->table('enlaces_frentes');
        if ($id) {
            $t->where('id', $id)->update($datos);
        } else {
            $t->insert($datos + ['estado' => 'activo', 'orden' => 100, 'created_at' => $ahora]);
            $id = $this->db()->insertID();
        }

        return redirect()->to(site_url('enlaces/descubre/frente/' . $id))->with('mensaje', 'Guardado.');
    }

    public function guardarPerfil()
    {
        $this->red->fijarAjuste('perfil', mb_substr(trim((string) $this->request->getPost('perfil')), 0, 3000));

        return redirect()->to(site_url('enlaces/descubre/frentes'))->with('mensaje', 'Guardado. Se tendrá en cuenta en lo próximo que le pidas.');
    }

    // ----------------------------------------------------------------- comunes

    private function db()
    {
        return \Config\Database::connect();
    }

    /**
     * «Todo lo que tienes sobre esto», por pasos: la página lo llama hasta que
     * `estado` sea «hecho». Con `rehacer=1` empieza de cero.
     */
    public function recopilar(int $id)
    {
        $f   = $this->red->frente($id);
        $rec = new EnlacesRecopilacion($this->red);
        if (! $f) {
            return $this->fallo('Eso ya no existe.', 404);
        }
        if (! $rec->disponible()) {
            return $this->fallo('Falta la migración: ejecuta php spark migrate.', 500);
        }
        session_write_close();
        set_time_limit(180);
        try {
            $todo = $rec->todo($id);
            if (! $todo || $this->request->getPost('rehacer')) {
                $todo = $rec->empezar($f);
            } elseif ($todo['estado'] === 'revisando') {
                $todo = $rec->paso($f, $todo);
            } elseif ($this->request->getPost('nuevos')) {
                $todo = $rec->actualizar($f, $todo);
            }
        } catch (\RuntimeException $e) {
            return $this->fallo($e->getMessage(), 502);
        }

        return $this->response->setJSON([
            'estado' => $todo['estado'], 'total' => $todo['total'], 'vistos' => $todo['total'] - count($todo['pendientes']),
            'elegidos' => count($todo['elegidos']), 'anadidos' => isset($todo['antes']) ? count($todo['elegidos']) - $todo['antes'] : null,
        ]);
    }

    /** Documento, por pasos (una sección por llamada). */
    public function documento(int $id)
    {
        $f   = $this->red->frente($id);
        $rec = new EnlacesRecopilacion($this->red);
        if (! $f || ! $rec->disponible()) {
            return $this->fallo($f ? 'Falta la migración: ejecuta php spark migrate.' : 'Eso ya no existe.', $f ? 500 : 404);
        }
        session_write_close();
        set_time_limit(180);
        try {
            $d = $rec->documentoPaso($f);
        } catch (\RuntimeException $e) {
            return $this->fallo($e->getMessage(), 502);
        }

        return $this->response->setJSON(['estado' => $d['estado'], 'hechas' => $d['hechas'], 'total' => $d['total']]);
    }

    private function fallo(string $msg, int $codigo = 422)
    {
        return $this->response->setStatusCode($codigo)->setJSON(['error' => $msg]);
    }

    private function itemsDeFrentes(array $frentes): array
    {
        return $this->red->items(array_merge([], ...array_map([RedEnlaces::class, 'idsDeFrente'], $frentes)));
    }

    private function gruposDeFrentes(array $frentes): array
    {
        return $this->red->grupos(array_values(array_unique(array_merge([], ...array_map(static fn ($f) => $f['informe']['grupos'] ?? [], $frentes)))));
    }

    private function itemsDeTextos(array $textos): array
    {
        preg_match_all('/#(\d{1,6})\b/', implode(' ', $textos), $m);

        return $this->red->items($m[1]);
    }
}
