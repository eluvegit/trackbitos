<?php

namespace App\Controllers;

use App\Models\MoodboardItemModel;
use App\Models\RodajesEscenaImagenModel;
use App\Services\InspiracionServicio;

/**
 * Inspiración: galería de las imágenes que llegan por el bot de Telegram (o se
 * suben aquí), ya clasificadas por la IA, y tableros libres para montarlas.
 * Guardar y clasificar está en InspiracionServicio.
 */
class Inspiracion extends BaseController
{
    private const POR_PAGINA = 60;

    /** Palabras que no ayudan a buscar («contraluz con humo»). */
    private const VACIAS = ['con', 'sin', 'del', 'los', 'las', 'una', 'uno', 'unos', 'unas', 'que', 'por', 'para', 'the', 'and'];

    private $db;
    private InspiracionServicio $ins;

    public function __construct()
    {
        $this->db  = db_connect();
        $this->ins = new InspiracionServicio();
    }

    // --------------------------------------------------------------- galería

    public function index(?int $abrir = null)
    {
        if (! $this->ins->disponible()) {
            return redirect()->to(site_url('dashboard'))->with('error', 'Falta pasar la migración de Inspiración (php spark migrate).');
        }
        $f      = $this->filtros();
        $pagina = max(1, (int) $this->request->getGet('p'));
        $total  = $this->consulta($f)->countAllResults();
        $filas  = $this->consulta($f)->select('i.*')->orderBy('i.created_at', 'DESC')->orderBy('i.id', 'DESC')
            ->limit(self::POR_PAGINA, ($pagina - 1) * self::POR_PAGINA)->get()->getResultArray();
        $datos = ['imagenes' => $filas, 'hayMas' => $pagina * self::POR_PAGINA < $total];

        if ($this->request->getGet('parcial')) {
            return $this->response->setJSON(['html' => view('inspiracion/_tarjetas', $datos), 'total' => $total, 'hayMas' => $datos['hayMas']]);
        }

        $cuenta = array_column($this->db->table('inspiracion_imagen_categorias')->select('categoria_id, COUNT(*) AS n')->groupBy('categoria_id')->get()->getResultArray(), 'n', 'categoria_id');

        return view('inspiracion/index', $datos + [
            'f'          => $f,
            'total'      => $total,
            'enTotal'    => $this->db->table('inspiracion_imagenes')->where('borrada_at', null)->countAllResults(),
            'categorias' => array_map(static fn ($c) => $c + ['n' => (int) ($cuenta[$c['id']] ?? 0)], $this->ins->categorias()),
            'etiquetas'  => $this->ins->etiquetas(400),
            'pendientes' => $this->ins->pendientes(),
            'abrir'      => $abrir,
        ]);
    }

    private function filtros(): array
    {
        $g = fn (string $k) => trim((string) $this->request->getGet($k));

        return [
            'q'     => mb_substr($g('q'), 0, 200),
            'cat'   => (int) $g('cat'),
            'tag'   => $g('tag'),
            'color' => isset(InspiracionServicio::COLORES[$g('color')]) ? $g('color') : '',
            'fav'   => $g('fav') === '1',
        ];
    }

    private function consulta(array $f)
    {
        $q = $this->db->table('inspiracion_imagenes i')->where('i.borrada_at', null);
        if ($f['cat']) {
            $q->where('EXISTS (SELECT 1 FROM inspiracion_imagen_categorias ic WHERE ic.imagen_id = i.id AND ic.categoria_id = ' . $f['cat'] . ')', null, false);
        }
        if ($f['tag'] !== '') {
            $q->where('EXISTS (SELECT 1 FROM inspiracion_imagen_etiquetas ie WHERE ie.imagen_id = i.id AND ie.etiqueta = ' . $this->db->escape($f['tag']) . ')', null, false);
        }
        if ($f['color'] !== '') {
            $q->like('i.colores', ',' . $f['color'] . ',');
        }
        if ($f['fav']) {
            $q->where('i.favorita', 1);
        }
        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($f['q']), -1, PREG_SPLIT_NO_EMPTY) as $p) {
            if (mb_strlen($p) < 3 && ! ctype_digit($p) || in_array($p, self::VACIAS, true)) {
                continue;
            }
            $p = mb_strlen($p) > 4 ? rtrim($p, 's') : $p; // «retratos» encuentra «retrato»
            $l = $this->db->escape('%' . $this->db->escapeLikeString($p) . '%') . " ESCAPE '!'";
            $q->where("(i.titulo LIKE $l OR i.descripcion LIKE $l OR i.nota LIKE $l OR i.colores LIKE $l"
                . " OR EXISTS (SELECT 1 FROM inspiracion_imagen_etiquetas t WHERE t.imagen_id = i.id AND t.etiqueta LIKE $l)"
                . " OR EXISTS (SELECT 1 FROM inspiracion_imagen_categorias k JOIN inspiracion_categorias c ON c.id = k.categoria_id WHERE k.imagen_id = i.id AND c.nombre LIKE $l))", null, false);
        }

        return $q;
    }

    // ---------------------------------------------------------------- ficha

    public function datos(int $id)
    {
        $f = $this->ins->porIds([$id])[0] ?? null;
        if (! $f) {
            return $this->fallo('Esa imagen ya no está.', 404);
        }

        return $this->response->setJSON([
            'id'          => (int) $f['id'],
            'src'         => InspiracionServicio::url($f['fichero']),
            'mini'        => InspiracionServicio::url($f['mini']),
            'ancho'       => (int) $f['ancho'],
            'alto'        => (int) $f['alto'],
            'titulo'      => $f['titulo'],
            'ia'          => (int) $f['titulo_ia'] === 1,
            'pendiente'   => $f['estado'] === 'pendiente',
            'descripcion' => (string) $f['descripcion'],
            'nota'        => (string) $f['nota'],
            'fuente'      => preg_match('~^https?://~i', (string) $f['fuente_url']) ? $f['fuente_url'] : '',
            'favorita'    => (int) $f['favorita'] === 1,
            'fecha'       => date('d/m/Y', strtotime($f['created_at'])),
            'categorias'  => array_keys($f['categorias']),
            'etiquetas'   => $f['etiquetas'],
            'tableros'    => $this->db->table('inspiracion_tablero_imagenes ti')->select('t.id, t.nombre')
                ->join('inspiracion_tableros t', 't.id = ti.tablero_id')->where('ti.imagen_id', $id)->get()->getResultArray(),
        ]);
    }

    public function guardar(int $id)
    {
        $antes = $this->ins->porIds([$id])[0] ?? null;
        if (! $antes) {
            return $this->fallo('Esa imagen ya no está.', 404);
        }
        $d       = $this->request->getJSON(true) ?? [];
        $titulo  = mb_substr(trim((string) ($d['titulo'] ?? '')), 0, 160);
        $validas = array_map('intval', array_column($this->ins->categorias(), 'id'));

        $this->db->transStart();
        $this->db->table('inspiracion_imagenes')->where('id', $id)->update([
            'titulo'      => $titulo,
            // Al pasar de imagen se guarda solo: eso no da por bueno lo de la IA si no se ha tocado
            'titulo_ia'   => ! empty($d['auto']) && $titulo === $antes['titulo'] && $this->iguales($d['categorias'] ?? [], array_keys($antes['categorias'])) && $this->iguales($d['etiquetas'] ?? [], $antes['etiquetas']) ? $antes['titulo_ia'] : 0,
            'descripcion' => trim((string) ($d['descripcion'] ?? '')) ?: null,
            'nota'        => trim((string) ($d['nota'] ?? '')) ?: null,
        ] + ($titulo !== '' ? ['estado' => 'lista'] : []));
        $this->ins->ponerCategorias($id, array_intersect(array_map('intval', (array) ($d['categorias'] ?? [])), $validas));
        $this->ins->ponerEtiquetas($id, array_map('strval', (array) ($d['etiquetas'] ?? [])));
        $this->db->transComplete();

        return $this->datos($id);
    }

    /** Vuelve a pasar la IA (con la nota que se acabe de escribir, si la hay). */
    public function reclasificar(int $id)
    {
        set_time_limit(150);
        $d = $this->request->getJSON(true) ?? [];
        if (array_key_exists('nota', $d)) {
            $this->db->table('inspiracion_imagenes')->where('id', $id)->update(['nota' => trim((string) $d['nota']) ?: null]);
        }
        try {
            $this->ins->clasificar($id);
        } catch (\RuntimeException $e) {
            return $this->fallo($e->getMessage(), 502);
        }

        return $this->datos($id);
    }

    public function favorita(int $id)
    {
        $this->db->table('inspiracion_imagenes')->where('id', $id)->where('borrada_at', null)->set('favorita', '1 - favorita', false)->update();

        return $this->datos($id);
    }

    public function borrar()
    {
        return $this->response->setJSON(['ok' => true, 'borradas' => $this->ins->borrar($this->ids())]);
    }

    // --------------------------------------------------------------- entrada

    public function subir()
    {
        set_time_limit(120);
        $sal = ['nuevas' => 0, 'duplicadas' => 0, 'errores' => [], 'ids' => []];
        foreach ($this->request->getFileMultiple('imagenes') ?? [] as $file) {
            if (! $file || ! $file->isValid()) {
                $sal['errores'][] = ($file ? $file->getClientName() . ': ' . $file->getErrorString() : 'Fichero no válido');
                continue;
            }
            try {
                $r = $this->ins->guardar((string) file_get_contents($file->getTempName()), ['origen' => 'web']);
                $sal[$r['estado'] === 'nueva' ? 'nuevas' : 'duplicadas']++;
                $sal['ids'][] = $r['id'];
            } catch (\RuntimeException $e) {
                $sal['errores'][] = $file->getClientName() . ': ' . $e->getMessage();
            }
        }
        if (! $sal['ids'] && ! $sal['errores']) {
            return $this->fallo('No ha llegado ninguna imagen.');
        }

        return $this->response->setJSON($sal);
    }

    /** Un paso de clasificación de lo pendiente; la página lo repite hasta acabar. */
    public function preparar()
    {
        set_time_limit(150);

        return $this->response->setJSON($this->ins->tanda());
    }

    /** Un paso de recuperar imágenes que ya se mandaron al bot en su día. */
    public function recuperar()
    {
        set_time_limit(180);

        return $this->response->setJSON($this->ins->recuperar((int) $this->request->getPost('desde')));
    }

    // ---------------------------------------------------------------- llevar

    public function destinos()
    {
        $situaciones = [];
        foreach ($this->db->table('situaciones')->orderBy('orden')->get()->getResultArray() as $s) {
            $situaciones[$s['sesion_id']][] = ['id' => (int) $s['id'], 'nombre' => $s['nombre']];
        }
        $tomas = [];
        foreach ($this->db->table('rodajes_escenas')->select('id, proyecto_id, escena_bloque, escena_tomas, escena_descripcion')->where('deleted_at', null)->orderBy('orden')->orderBy('id')->get()->getResultArray() as $e) {
            $nombre = trim(($e['escena_tomas'] ? $e['escena_tomas'] . ' · ' : '') . preg_replace('/\s+/u', ' ', strip_tags((string) ($e['escena_descripcion'] ?: $e['escena_bloque']))), ' ·');
            $tomas[$e['proyecto_id']][] = ['id' => (int) $e['id'], 'nombre' => mb_strimwidth($nombre !== '' ? $nombre : 'Toma #' . $e['id'], 0, 80, '…')];
        }

        return $this->response->setJSON([
            'tableros' => $this->db->table('inspiracion_tableros')->select('id, nombre')->orderBy('updated_at', 'DESC')->get()->getResultArray(),
            'sesiones' => array_map(static fn ($s) => ['id' => (int) $s['id'], 'nombre' => $s['titulo'], 'hijos' => $situaciones[$s['id']] ?? []],
                $this->db->table('sesiones')->select('id, titulo')->orderBy('id', 'DESC')->get()->getResultArray()),
            'rodajes'  => array_values(array_filter(array_map(static fn ($p) => ['id' => (int) $p['id'], 'nombre' => $p['titulo'], 'hijos' => $tomas[$p['id']] ?? []],
                $this->db->table('rodajes_proyectos')->select('id, titulo')->where('deleted_at', null)->orderBy('id', 'DESC')->get()->getResultArray()), static fn ($p) => $p['hijos'])),
        ]);
    }

    /**
     * Lleva imágenes a un tablero (referencia) o al moodboard de una sesión /
     * la inspiración de una toma (COPIA del fichero: allí borrar el elemento
     * borra también su fichero).
     */
    public function llevar()
    {
        $d        = $this->request->getJSON(true) ?? [];
        $imagenes = $this->ins->porIds($this->ids());
        $a        = (int) ($d['id'] ?? 0);
        $hijo     = (int) ($d['hijo'] ?? 0);
        if (! $imagenes) {
            return $this->fallo('No hay ninguna imagen elegida.');
        }

        switch ($d['destino'] ?? '') {
            case 'tablero':
                $nombre = mb_substr(trim((string) ($d['nombre'] ?? '')), 0, 120);
                if (! $a && $nombre === '') {
                    return $this->fallo('Ponle un nombre al tablero.');
                }
                if (! $a) {
                    $a = $this->nuevoTablero($nombre);
                } elseif (! $this->db->table('inspiracion_tableros')->where('id', $a)->countAllResults()) {
                    return $this->fallo('Ese tablero ya no existe.', 404);
                }
                $n = $this->colocarEnTablero($a, $imagenes);

                return $this->response->setJSON(['ok' => true, 'n' => $n, 'url' => site_url("inspiracion/tableros/$a"), 'sitio' => 'el tablero']);

            case 'sesion':
                if (! $this->db->table('sesiones')->where('id', $a)->countAllResults()) {
                    return $this->fallo('Elige una sesión.');
                }
                if ($hijo && ! $this->db->table('situaciones')->where('id', $hijo)->where('sesion_id', $a)->countAllResults()) {
                    $hijo = 0;
                }
                $m     = new MoodboardItemModel();
                $orden = $m->where('sesion_id', $a)->countAllResults();
                $n     = 0;
                foreach ($imagenes as $f) {
                    $ruta = $this->copiar($f, "uploads/sesiones/$a");
                    if ($ruta !== null) {
                        $m->insert(['sesion_id' => $a, 'situacion_id' => $hijo ?: null, 'origen' => 'archivo', 'ruta_archivo' => $ruta, 'nota' => mb_substr($f['titulo'], 0, 255) ?: null, 'orden' => $orden++]);
                        $n++;
                    }
                }

                return $this->copiadas($n, site_url("sesiones/$a"), 'el moodboard');

            case 'toma':
                $toma = $this->db->table('rodajes_escenas')->select('id, proyecto_id')->where('id', $hijo)->where('deleted_at', null)->get()->getRowArray();
                if (! $toma) {
                    return $this->fallo('Elige una toma.');
                }
                $m = new RodajesEscenaImagenModel();
                $n = 0;
                foreach ($imagenes as $f) {
                    $ruta = $this->copiar($f, "images/rodajes/$hijo");
                    if ($ruta !== null) {
                        $m->insert(['escena_id' => $hijo, 'categoria' => 'inspiracion', 'ruta' => $ruta, 'titulo' => mb_substr($f['titulo'], 0, 150)]);
                        $n++;
                    }
                }

                return $this->copiadas($n, site_url("rodajes/{$toma['proyecto_id']}/escenas/$hijo"), 'la toma');
        }

        return $this->fallo('Elige adónde llevarlas.');
    }

    private function copiadas(int $n, string $url, string $sitio)
    {
        return $n ? $this->response->setJSON(['ok' => true, 'n' => $n, 'url' => $url, 'sitio' => $sitio]) : $this->fallo('No se han podido copiar los ficheros.', 500);
    }

    private function copiar(array $f, string $dir): ?string
    {
        if (! is_dir(FCPATH . $dir)) {
            @mkdir(FCPATH . $dir, 0775, true);
        }
        $ruta = $dir . '/' . bin2hex(random_bytes(8)) . '.' . pathinfo($f['fichero'], PATHINFO_EXTENSION);

        return @copy(FCPATH . InspiracionServicio::CARPETA . '/' . $f['fichero'], FCPATH . $ruta) ? $ruta : null;
    }

    // -------------------------------------------------------------- tableros

    public function tableros()
    {
        $tableros = $this->db->table('inspiracion_tableros')->orderBy('updated_at', 'DESC')->get()->getResultArray();
        $minis    = [];
        foreach ($this->db->table('inspiracion_tablero_imagenes ti')->select('ti.tablero_id, i.mini')
            ->join('inspiracion_imagenes i', 'i.id = ti.imagen_id')->orderBy('ti.y')->orderBy('ti.x')->get()->getResultArray() as $m) {
            $minis[$m['tablero_id']][] = $m['mini'];
        }

        return view('inspiracion/tableros', ['tableros' => $tableros, 'minis' => $minis]);
    }

    public function tableroCrear()
    {
        $nombre = mb_substr(trim((string) $this->request->getPost('nombre')), 0, 120);
        if ($nombre === '') {
            return redirect()->back()->with('error', 'Ponle un nombre al tablero.');
        }

        return redirect()->to(site_url('inspiracion/tableros/' . $this->nuevoTablero($nombre)));
    }

    private function nuevoTablero(string $nombre): int
    {
        $ahora = date('Y-m-d H:i:s');
        $this->db->table('inspiracion_tableros')->insert(['nombre' => $nombre, 'created_at' => $ahora, 'updated_at' => $ahora]);

        return (int) $this->db->insertID();
    }

    /** Las coloca debajo de lo que haya, en tres columnas. Las que ya estaban no se tocan. */
    private function colocarEnTablero(int $id, array $imagenes): int
    {
        $ya    = $this->piezasTablero($id);
        $fondo = $z = 0;
        foreach ($ya as $p) {
            $fondo = max($fondo, $p['y'] + (int) ceil($p['w'] * $p['alto'] / $p['ancho']) + 12);
            $z     = max($z, (int) $p['z']);
        }
        $cols = [$fondo, $fondo, $fondo];
        $ids  = array_column($ya, 'imagen_id');
        $n    = 0;
        foreach ($imagenes as $f) {
            if (in_array($f['id'], $ids)) {
                continue;
            }
            $c = (int) array_search(min($cols), $cols, true);
            $this->db->table('inspiracion_tablero_imagenes')->insert(['tablero_id' => $id, 'imagen_id' => $f['id'], 'x' => $c * 337, 'y' => $cols[$c], 'w' => 325, 'z' => ++$z]);
            $cols[$c] += (int) ceil(325 * $f['alto'] / $f['ancho']) + 12;
            $n++;
        }
        $this->tocar($id);

        return $n;
    }

    private function piezasTablero(int $id): array
    {
        return $this->db->table('inspiracion_tablero_imagenes ti')->select('ti.*, i.titulo, i.fichero, i.mini, i.ancho, i.alto, i.tono')
            ->join('inspiracion_imagenes i', 'i.id = ti.imagen_id')->where('ti.tablero_id', $id)->orderBy('ti.z')->get()->getResultArray();
    }

    private function tocar(int $id): void
    {
        $this->db->table('inspiracion_tableros')->where('id', $id)->update(['updated_at' => date('Y-m-d H:i:s')]);
    }

    public function tablero(int $id)
    {
        $t = $this->db->table('inspiracion_tableros')->where('id', $id)->get()->getRowArray();
        if (! $t) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Tablero no encontrado');
        }

        return view('inspiracion/tablero', ['t' => $t, 'piezas' => $this->piezasTablero($id)]);
    }

    /** Nombre y/o posiciones: {nombre?, piezas?: [{id, x, y, w, z}]}. */
    public function tableroGuardar(int $id)
    {
        $d      = $this->request->getJSON(true) ?? [];
        $nombre = mb_substr(trim((string) ($d['nombre'] ?? '')), 0, 120);
        if ($nombre !== '') {
            $this->db->table('inspiracion_tableros')->where('id', $id)->update(['nombre' => $nombre]);
        }
        $this->db->transStart();
        foreach ((array) ($d['piezas'] ?? []) as $p) {
            $w = max(60, min(1000, (int) ($p['w'] ?? 325)));
            $this->db->table('inspiracion_tablero_imagenes')->where('tablero_id', $id)->where('imagen_id', (int) ($p['id'] ?? 0))->update([
                'x' => max(0, min(1000 - $w, (int) ($p['x'] ?? 0))),
                'y' => max(0, min(100000, (int) ($p['y'] ?? 0))),
                'w' => $w,
                'z' => (int) ($p['z'] ?? 0),
            ]);
        }
        $this->tocar($id);
        $this->db->transComplete();

        return $this->response->setJSON(['ok' => true]);
    }

    public function tableroQuitar(int $id)
    {
        $ids = $this->ids();
        if ($ids) {
            $this->db->table('inspiracion_tablero_imagenes')->where('tablero_id', $id)->whereIn('imagen_id', $ids)->delete();
            $this->tocar($id);
        }

        return $this->response->setJSON(['ok' => true]);
    }

    public function tableroBorrar(int $id)
    {
        $this->db->table('inspiracion_tablero_imagenes')->where('tablero_id', $id)->delete();
        $this->db->table('inspiracion_tableros')->where('id', $id)->delete();

        return redirect()->to(site_url('inspiracion/tableros'))->with('success', 'Tablero borrado. Las imágenes siguen en la galería.');
    }

    // ------------------------------------------------------------ categorías

    public function categorias()
    {
        $cuenta = array_column($this->db->table('inspiracion_imagen_categorias')->select('categoria_id, COUNT(*) AS n')->groupBy('categoria_id')->get()->getResultArray(), 'n', 'categoria_id');

        return view('inspiracion/categorias', ['categorias' => $this->ins->categorias(), 'cuenta' => $cuenta]);
    }

    /** Todas de una vez: cat[id][nombre|descripcion], y nueva[nombre|descripcion]. */
    public function categoriaGuardar()
    {
        foreach ((array) $this->request->getPost('cat') as $id => $c) {
            $nombre = mb_substr(trim((string) ($c['nombre'] ?? '')), 0, 80);
            if ($nombre !== '') {
                $this->db->table('inspiracion_categorias')->where('id', (int) $id)->update(['nombre' => $nombre, 'descripcion' => trim((string) ($c['descripcion'] ?? '')) ?: null]);
            }
        }
        $n      = (array) $this->request->getPost('nueva');
        $nombre = mb_substr(trim((string) ($n['nombre'] ?? '')), 0, 80);
        if ($nombre !== '') {
            $orden = (int) ($this->db->table('inspiracion_categorias')->selectMax('orden')->get()->getRow()->orden ?? 0) + 1;
            $this->db->table('inspiracion_categorias')->insert(['nombre' => $nombre, 'descripcion' => trim((string) ($n['descripcion'] ?? '')) ?: null, 'orden' => $orden]);
        }

        return redirect()->to(site_url('inspiracion/categorias'))->with('success', 'Categorías guardadas.');
    }

    public function categoriaBorrar(int $id)
    {
        $this->db->table('inspiracion_imagen_categorias')->where('categoria_id', $id)->delete();
        $this->db->table('inspiracion_categorias')->where('id', $id)->delete();

        return redirect()->to(site_url('inspiracion/categorias'))->with('success', 'Categoría borrada. Sus imágenes siguen en la galería.');
    }

    // ------------------------------------------------------------ utilidades

    private function iguales($a, array $b): bool
    {
        $a = array_map('strval', (array) $a);
        $b = array_map('strval', $b);
        sort($a);
        sort($b);

        return $a === $b;
    }

    /** @return list<int> ids del cuerpo JSON */
    private function ids(): array
    {
        return array_values(array_unique(array_filter(array_map('intval', (array) (($this->request->getJSON(true) ?? [])['ids'] ?? [])))));
    }

    private function fallo(string $texto, int $codigo = 422)
    {
        return $this->response->setStatusCode($codigo)->setJSON(['error' => $texto]);
    }
}
