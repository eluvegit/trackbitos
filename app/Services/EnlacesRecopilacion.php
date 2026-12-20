<?php

namespace App\Services;

use App\Libraries\RedEnlaces;

/**
 * «Todo lo que tienes sobre esto» y «Documento» de un frente de Descubre.
 *
 * El informe normal da 3-5 enlaces escogidos; esto reúne TODO lo relacionado:
 *  1. empezar(): Haiku piensa subtemas, grupos del mapa que tocan el tema y
 *     palabras relacionadas (sinónimos, conceptos, en castellano e inglés);
 *     con eso se juntan candidatos (enlaces de esos grupos + los que casan por
 *     palabras en título, ficha, texto de la web, notas o etiquetas).
 *  2. paso(): Haiku revisa una tanda de candidatos y se queda con los que de
 *     verdad tratan el tema, cada uno en su subtema. Se repite hasta acabar.
 *  3. documentoPaso(): Sonnet escribe una sección por subtema y al final el
 *     resumen, por dónde empezar y qué falta.
 * Todo va por pasos cortos (una llamada a la IA cada uno) para no pasar del
 * tiempo de una petición web; la página los encadena.
 *
 * La IA no ve los vídeos: trabaja con la ficha de cada enlace, el texto de su
 * web y tus notas.
 */
class EnlacesRecopilacion
{
    public const MODELO_DOC     = 'claude-sonnet-5-5';
    private const LOTE          = 45;
    private const MAX_CANDIDATOS = 600;
    private const MAX_POR_SECCION = 45;

    private $db;

    public function __construct(private RedEnlaces $red)
    {
        $this->db = \Config\Database::connect();
    }

    public function disponible(): bool
    {
        return $this->db->fieldExists('todo', 'enlaces_frentes');
    }

    public static function situacion(array $f): string
    {
        $s = $f['titulo'] === $f['descripcion'] || trim((string) $f['descripcion']) === '' ? $f['titulo'] : $f['titulo'] . ".\n" . $f['descripcion'];
        if (! empty($f['propuesta']['experimento'])) {
            $s .= "\nPrimer experimento que quiere probar: " . $f['propuesta']['experimento'];
        }

        return $s;
    }

    /** @return array|null el JSON de `todo` de un frente */
    public function todo(int $id): ?array
    {
        $j = $this->db->table('enlaces_frentes')->select('todo')->where('id', $id)->get()->getRow('todo');

        return $j ? (json_decode($j, true) ?: null) : null;
    }

    public function documento(int $id): ?array
    {
        $j = $this->db->table('enlaces_frentes')->select('documento')->where('id', $id)->get()->getRow('documento');

        return $j ? (json_decode($j, true) ?: null) : null;
    }

    private function guardar(int $id, string $campo, ?array $valor): void
    {
        $datos = [$campo => $valor === null ? null : json_encode($valor, JSON_UNESCAPED_UNICODE), 'updated_at' => date('Y-m-d H:i:s')];
        if ($campo === 'documento') {
            $datos['documento_at'] = $valor && ($valor['estado'] ?? '') === 'hecho' ? date('Y-m-d H:i:s') : null;
        }
        $this->db->table('enlaces_frentes')->where('id', $id)->update($datos);
    }

    // ------------------------------------------------------------ recopilar

    /**
     * Primer paso: plan y candidatos. Borra el documento anterior (sería de otra lista).
     *
     * @throws \RuntimeException si la IA falla
     */
    public function empezar(array $f): array
    {
        $desde  = date('Y-m-d H:i:s'); // lo que cambie a partir de ahora se revisará como «nuevo»
        $grupos = $this->red->grupos();
        $mapa   = '';
        $tema   = null;
        foreach ($grupos as $g) {
            if ($g['tema'] !== $tema) {
                $tema  = $g['tema'];
                $mapa .= "\n== $tema ==\n";
            }
            $mapa .= "[{$g['id']}] {$g['nombre']}: {$g['para_que']}\n";
        }
        $L = static fn (array $de) => ['type' => 'array', 'items' => $de];
        $p = RedEnlacesIA::llamar(
            RedEnlacesIA::MODELO_MAPA,
            'Una persona quiere reunir TODO lo que tiene guardado sobre un tema para estudiarlo a fondo. ' . $this->red->ajuste('perfil')
            . ' Dado el tema y el mapa de grupos de su colección: '
            . '«subtemas»: de 3 a 8 apartados en que dividir el tema (nombres cortos, en castellano), pensando en lo que la persona necesitaría saber. '
            . '«grupos»: TODOS los números de grupo donde probablemente haya enlaces sobre el tema o que le sirvan directamente (sé generoso, hasta 40). '
            . '«palabras»: de 15 a 40 palabras o raíces cortas para buscar en títulos y descripciones: sinónimos, conceptos relacionados, síntomas, técnicas, herramientas, nombres propios, en castellano y en inglés (p. ej. para TDAH: tdah, adhd, hiperactiv, déficit de atención, concentra, foco, procrastin, dopamin, multitarea, distrac, pomodoro…). Sin palabras tan genéricas que casen con todo.',
            'TEMA' . "\n" . self::situacion($f) . "\n\nGRUPOS\n$mapa",
            ['type' => 'object', 'additionalProperties' => false, 'required' => ['subtemas', 'grupos', 'palabras'], 'properties' => [
                'subtemas' => $L(['type' => 'string']), 'grupos' => $L(['type' => 'integer']), 'palabras' => $L(['type' => 'string']),
            ]],
            6000
        );

        $subtemas = array_slice(array_values(array_unique(array_filter(array_map(static fn ($s) => mb_substr(trim($s), 0, 60), $p['subtemas'])))), 0, 8) ?: ['General'];
        $gids     = array_slice(array_values(array_filter(array_unique(array_map('intval', $p['grupos'])), static fn ($g) => isset($grupos[$g]))), 0, 40);
        $palabras = array_slice(array_values(array_unique(array_filter(array_map(static fn ($w) => mb_strtolower(trim($w)), $p['palabras']), static fn ($w) => mb_strlen($w) >= 3 || in_array($w, ['ia', 'ai', '3d'], true)))), 0, 40);

        $ids = [];
        foreach ($gids as $g) {
            foreach ($this->red->itemsDeGrupo($g) as $e) {
                $ids[(int) $e['id']] = true;
            }
        }
        foreach ($this->porPalabras($palabras) as $id) {
            $ids[$id] = true;
        }
        $ids = array_slice(array_keys($ids), 0, self::MAX_CANDIDATOS);

        $todo = [
            'estado' => $ids ? 'revisando' : 'hecho', 'subtemas' => $subtemas, 'palabras' => $palabras, 'grupos' => $gids,
            'pendientes' => $ids, 'total' => count($ids), 'elegidos' => [], 'at' => date('Y-m-d H:i:s'), 'revisado' => $desde,
        ];
        $this->guardar((int) $f['id'], 'todo', $todo);
        $this->guardar((int) $f['id'], 'documento', null);

        return $todo;
    }

    /**
     * Ids que casan con alguna palabra en título, notas, ficha, web o etiquetas (sin los «no me vale»).
     * Con $desde: solo enlaces nuevos o cambiados desde esa fecha (alta, edición o ficha nueva), y
     * también los que estén en alguno de $grupos.
     */
    private function porPalabras(array $palabras, ?string $desde = null, array $grupos = []): array
    {
        if (! $palabras && ! $grupos) {
            return [];
        }
        $info = (new EnlacesInfoService())->disponible();
        $o    = [];
        foreach ($palabras as $w) {
            $l   = $this->db->escape('%' . $this->db->escapeLikeString($w) . '%');
            // Columna a columna: los cotejamientos de las tablas pueden no coincidir
            $o[] = "e.titulo LIKE $l ESCAPE '!'";
            $o[] = "e.extra LIKE $l ESCAPE '!'";
            $o[] = "CONCAT_WS(' ', f.conceptos, f.sirve_para, f.ensena) LIKE $l ESCAPE '!'";
            if ($info) {
                $o[] = "CONCAT_WS(' ', i.titulo, i.texto) LIKE $l ESCAPE '!'";
            }
            $o[] = "EXISTS (SELECT 1 FROM enlaces_item_etiquetas eie JOIN enlaces_etiquetas t ON t.id = eie.etiqueta_id WHERE eie.item_id = e.id AND t.nombre LIKE $l ESCAPE '!')";
        }
        if ($grupos) {
            $o[] = 'EXISTS (SELECT 1 FROM enlaces_grupo_items gi WHERE gi.item_id = e.id AND gi.grupo_id IN (' . implode(',', array_map('intval', $grupos)) . '))';
        }
        $cambio = '';
        if ($desde !== null) {
            $d      = $this->db->escape($desde);
            $cambio = " AND (e.created_at > $d OR e.updated_at > $d OR f.created_at > $d)";
        }
        $sql = 'SELECT e.id FROM enlaces_items e LEFT JOIN enlaces_fichas f ON f.item_id = e.id'
            . ($info ? ' LEFT JOIN enlaces_info i ON i.huella = MD5(TRIM(e.url))' : '')
            . ' LEFT JOIN enlaces_marcas m ON m.item_id = e.id'
            . ' WHERE e.archivado_at IS NULL AND (m.marca IS NULL OR m.marca <> \'no\')' . $cambio . ' AND (' . implode(' OR ', $o) . ')'
            . ' ORDER BY e.id DESC LIMIT ' . self::MAX_CANDIDATOS;

        return array_map('intval', array_column($this->db->query($sql)->getResultArray(), 'id'));
    }

    /** Enlaces nuevos o cambiados desde la última revisión que podrían ser del tema (aún sin mirar). */
    public function nuevos(array $todo): array
    {
        if (($todo['estado'] ?? '') !== 'hecho' || empty($todo['revisado'])) {
            return [];
        }
        $ya = array_flip(array_map('intval', array_keys($todo['elegidos'] ?? [])));

        return array_values(array_filter($this->porPalabras($todo['palabras'] ?? [], $todo['revisado'], $todo['grupos'] ?? []), static fn ($i) => ! isset($ya[$i])));
    }

    /** Pone a revisar solo lo nuevo; lo ya elegido se queda. */
    public function actualizar(array $f, array $todo): array
    {
        $ids = $this->nuevos($todo);
        $todo['revisado']   = date('Y-m-d H:i:s');
        $todo['pendientes'] = $ids;
        $todo['total']      = count($ids);
        $todo['antes']      = count($todo['elegidos']);
        $todo['estado']     = $ids ? 'revisando' : 'hecho';
        $this->guardar((int) $f['id'], 'todo', $todo);

        return $todo;
    }

    /** Una línea por enlace para la IA. */
    private function lineas(array $items, int $texto = 220): string
    {
        $tags = [];
        if ($items) {
            foreach ($this->db->table('enlaces_item_etiquetas eie')->select('eie.item_id, t.nombre')
                ->join('enlaces_etiquetas t', 't.id = eie.etiqueta_id')->whereIn('eie.item_id', array_keys($items))->get()->getResultArray() as $t) {
                $tags[(int) $t['item_id']][] = $t['nombre'];
            }
            $notas = array_column($this->db->table('enlaces_items')->select('id, extra')->whereIn('id', array_keys($items))->get()->getResultArray(), 'extra', 'id');
        }
        $c = static fn ($s, $n) => mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $s))), 0, $n, '…');
        $s = '';
        foreach ($items as $id => $e) {
            $s .= "#$id " . $c($e['titulo'] ?: ($e['info_titulo'] ?? ''), 160);
            foreach (['ensena' => 'enseña', 'sirve_para' => 'sirve'] as $k => $r) {
                if (trim((string) ($e[$k] ?? '')) !== '') {
                    $s .= " | $r: " . $c($e[$k], 200);
                }
            }
            if (trim((string) ($e['info_texto'] ?? '')) !== '') {
                $s .= ' | web: ' . $c($e['info_texto'], $texto);
            }
            if (trim((string) ($notas[$id] ?? '')) !== '') {
                $s .= ' | notas: ' . $c($notas[$id], 200);
            }
            if (isset($tags[$id])) {
                $s .= ' | etiquetas: ' . implode(', ', $tags[$id]);
            }
            $s .= ($e['marca'] ?? '') === 'sirvio' ? ' | LE SIRVIÓ' : '';
            $s .= "\n";
        }

        return $s;
    }

    /**
     * Revisa una tanda de candidatos.
     *
     * @throws \RuntimeException si la IA falla
     */
    public function paso(array $f, array $todo): array
    {
        $lote  = array_splice($todo['pendientes'], 0, self::LOTE);
        $items = $this->red->items($lote);
        if ($items) {
            $sub = implode("\n", array_map(static fn ($i, $s) => "[$i] $s", array_keys($todo['subtemas']), $todo['subtemas']));
            $r = RedEnlacesIA::llamar(
                RedEnlacesIA::MODELO_MAPA,
                'Una persona reúne todo lo que tiene guardado sobre un tema. Te paso enlaces candidatos (encontrados por grupo o por palabras, así que muchos NO son del tema). '
                . 'Devuelve en «elegidos» solo los que tratan el tema o le sirven claramente para él, cada uno con el número del subtema que mejor le va. '
                . 'Sé generoso con lo que de verdad toca el tema aunque sea de lado, pero descarta lo que solo comparte una palabra. Básate solo en los datos.',
                'TEMA' . "\n" . self::situacion($f) . "\n\nSUBTEMAS\n$sub\n\nCANDIDATOS\n" . $this->lineas($items, 160),
                ['type' => 'object', 'additionalProperties' => false, 'required' => ['elegidos'], 'properties' => ['elegidos' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['id', 'subtema'],
                    'properties' => ['id' => ['type' => 'integer'], 'subtema' => ['type' => 'integer']],
                ]]]],
                2500 + 30 * count($items)
            );
            foreach ($r['elegidos'] as $e) {
                $id = (int) $e['id'];
                if (isset($items[$id])) {
                    $todo['elegidos'][(string) $id] = isset($todo['subtemas'][(int) $e['subtema']]) ? (int) $e['subtema'] : 0;
                }
            }
        }
        if (! $todo['pendientes']) {
            $todo['estado'] = 'hecho';
            if (! isset($todo['antes'])) {
                $todo['at'] = date('Y-m-d H:i:s'); // búsqueda desde cero; al añadir lo nuevo, el documento sigue siendo de esta lista
            }
            $todo['cambiado'] = date('Y-m-d H:i:s');
        }
        $this->guardar((int) $f['id'], 'todo', $todo);

        return $todo;
    }

    /** @return array<int, list<int>> ids elegidos por subtema (solo los que tienen algo) */
    public static function porSubtema(array $todo): array
    {
        $sal = [];
        foreach ($todo['elegidos'] ?? [] as $id => $s) {
            $sal[(int) $s][] = (int) $id;
        }
        ksort($sal);

        return $sal;
    }

    // ------------------------------------------------------------ documento

    /**
     * Escribe la siguiente parte del documento: una sección por subtema y, al
     * final, el resumen. Empieza de cero si no hay documento.
     *
     * @throws \RuntimeException si la IA falla o no hay recopilación hecha
     */
    public function documentoPaso(array $f): array
    {
        $todo = $this->todo((int) $f['id']);
        if (! $todo || $todo['estado'] !== 'hecho' || ! $todo['elegidos']) {
            throw new \RuntimeException('Primero reúne todo lo que tienes sobre esto.');
        }
        $grupos = self::porSubtema($todo);
        $doc    = $this->documento((int) $f['id']);
        if (! $doc || ($doc['estado'] ?? '') === 'hecho' || ($doc['de'] ?? '') !== $todo['at']) {
            $doc = ['estado' => 'escribiendo', 'de' => $todo['at'], 'n' => count($todo['elegidos']), 'falta' => array_keys($grupos), 'secciones' => [], 'resumen' => '', 'empezar' => [], 'huecos' => ''];
        }

        $T = ['type' => 'string'];
        $N = ['type' => 'array', 'items' => ['type' => 'integer']];
        $estilo = ' Escribe en español directo, frases cortas, para la propia persona (de tú). No has visto los vídeos ni las webs: solo su ficha y descripción, así que no afirmes más de lo que dicen; cuando algo sea tuyo y no del enlace, que se note. '
            . 'Cita los enlaces en «enlaces» (sus números), nunca dentro del texto.';

        if ($doc['falta']) {
            $s     = array_shift($doc['falta']);
            $items = $this->red->items(array_slice($grupos[$s], 0, self::MAX_POR_SECCION));
            $r = RedEnlacesIA::llamar(
                self::MODELO_DOC,
                'Escribes una sección de un documento de estudio que reúne lo que una persona tiene guardado sobre un tema. ' . $this->red->ajuste('perfil')
                . ' Con los enlaces que te paso (todos suyos) escribe la sección del subtema indicado: «intro» (2-4 frases: qué es lo importante de este apartado) y «puntos»: de 3 a 10 ideas, consejos o técnicas concretas sacadas de esos enlaces, cada una con los enlaces de donde sale; junta los que digan lo mismo. Que se pueda leer y aplicar sin abrir los enlaces, y abrirlos para ampliar.'
                . $estilo,
                'TEMA' . "\n" . self::situacion($f) . "\n\nSUBTEMA: " . $todo['subtemas'][$s] . "\n\nENLACES\n" . $this->lineas($items, 400),
                ['type' => 'object', 'additionalProperties' => false, 'required' => ['intro', 'puntos'], 'properties' => [
                    'intro'  => $T,
                    'puntos' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['texto', 'enlaces'], 'properties' => ['texto' => $T, 'enlaces' => $N]]],
                ]],
                9000
            );
            $validos = array_keys($items);
            $doc['secciones'][] = [
                'subtema' => $s, 'titulo' => $todo['subtemas'][$s], 'intro' => (string) $r['intro'],
                'puntos'  => array_values(array_map(static fn ($p) => ['texto' => (string) $p['texto'], 'enlaces' => array_values(array_intersect(array_map('intval', $p['enlaces']), $validos))], $r['puntos'])),
            ];
        } else {
            $resumen = '';
            foreach ($doc['secciones'] as $sec) {
                $resumen .= "\n## {$sec['titulo']}\n{$sec['intro']}\n" . implode("\n", array_map(static fn ($p) => '- ' . $p['texto'] . ' [' . implode(',', $p['enlaces']) . ']', $sec['puntos'])) . "\n";
            }
            $r = RedEnlacesIA::llamar(
                self::MODELO_DOC,
                'Cierras un documento de estudio que reúne lo que una persona tiene guardado sobre un tema; ya tiene sus secciones. ' . $this->red->ajuste('perfil')
                . ' «resumen»: 3-6 frases con lo esencial de todo. «empezar»: de 3 a 6 pasos concretos por dónde empezar o qué probar ya, cada uno con los enlaces que ayudan (números que aparecen entre corchetes en las secciones). «huecos»: qué le falta en lo guardado y qué buscar exactamente.'
                . $estilo,
                'TEMA' . "\n" . self::situacion($f) . "\n\nSECCIONES\n$resumen",
                ['type' => 'object', 'additionalProperties' => false, 'required' => ['resumen', 'empezar', 'huecos'], 'properties' => [
                    'resumen' => $T, 'huecos' => $T,
                    'empezar' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['texto', 'enlaces'], 'properties' => ['texto' => $T, 'enlaces' => $N]]],
                ]],
                6000
            );
            $validos = array_map('intval', array_keys($todo['elegidos']));
            $doc['resumen'] = (string) $r['resumen'];
            $doc['huecos']  = (string) $r['huecos'];
            $doc['empezar'] = array_values(array_map(static fn ($p) => ['texto' => (string) $p['texto'], 'enlaces' => array_values(array_intersect(array_map('intval', $p['enlaces']), $validos))], $r['empezar']));
            $doc['estado']  = 'hecho';
        }
        $this->guardar((int) $f['id'], 'documento', $doc);

        return $doc + ['total' => count($grupos) + 1, 'hechas' => count($doc['secciones']) + ($doc['estado'] === 'hecho' ? 1 : 0)];
    }

    /** El documento en Markdown, para copiarlo o descargarlo. */
    public function markdown(array $f, array $doc): string
    {
        $ids = [];
        foreach ([...$doc['secciones'], ['puntos' => $doc['empezar']]] as $sec) {
            foreach ($sec['puntos'] as $p) {
                array_push($ids, ...$p['enlaces']);
            }
        }
        $items = $this->red->items($ids);
        $ref   = static function (array $en) use ($items): string {
            $l = [];
            foreach ($en as $i) {
                if (isset($items[$i])) {
                    $l[] = '[' . str_replace(['[', ']'], '', mb_strimwidth(trim((string) $items[$i]['titulo']) ?: 'enlace', 0, 60, '…')) . '](' . $items[$i]['url'] . ')';
                }
            }

            return $l ? ' — ' . implode(', ', $l) : '';
        };
        $md = '# ' . $f['titulo'] . "\n\n" . $doc['resumen'] . "\n\n## Por dónde empezar\n";
        foreach ($doc['empezar'] as $p) {
            $md .= '- ' . $p['texto'] . $ref($p['enlaces']) . "\n";
        }
        foreach ($doc['secciones'] as $s) {
            $md .= "\n## {$s['titulo']}\n\n{$s['intro']}\n\n";
            foreach ($s['puntos'] as $p) {
                $md .= '- ' . $p['texto'] . $ref($p['enlaces']) . "\n";
            }
        }
        if (trim($doc['huecos']) !== '') {
            $md .= "\n## Lo que te falta\n\n{$doc['huecos']}\n";
        }

        return $md;
    }
}
