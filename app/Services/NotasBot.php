<?php

namespace App\Services;

use App\Models\NotaModel;

/**
 * Notas desde Braintogram: apuntar lo que sea sin clasificarlo. Entra lo que
 * empieza por «nota» o «idea» (sin IA), lo que la IA reconoce como algo que
 * apuntar y lo que el bot no sabe a qué corresponde. El texto se guarda tal cual.
 */
class NotasBot
{
    private const ULTIMAS = 10;
    private const ENCONTRADAS = 8;

    private NotaModel $notas;

    public function __construct()
    {
        $this->notas = new NotaModel();
    }

    /** Hasta que se lance la migración, el resto del bot sigue como si esto no existiera. */
    public function disponible(): bool
    {
        return db_connect()->tableExists('notas');
    }

    /**
     * Lo que va de notas sin que haga falta la IA: responder a una, verlas, buscarlas o
     * «nota …» / «idea …». Null si el mensaje no va de eso.
     *
     * $admitePrefijo: false si responde a un enlace o una foto (allí «nota: …» es para ellos).
     */
    public function atender(int $chatId, ?int $messageId, ?array $citado, string $texto, bool $editado, bool $admitePrefijo): ?string
    {
        $texto = trim($texto);
        if ($texto === '') {
            return null;
        }

        $citada = $citado !== null ? $this->citada($chatId, $citado) : null;
        if ($citada !== null) {
            return $editado ? '✏️ Editar una respuesta no cambia la nota. Se corrige en ' . site_url('notas') : $this->responder($citada, $texto);
        }

        if (preg_match('~^/notas(?:@\w+)?$|^\W*(?:(?:dime|dame|ver|ens[eé][ñn]ame|mu[eé]strame|qu[eé]|tengo|mis|las|[uú]ltimas)\s+)*(?:notas|ideas)(?:\s+(?:tengo|apuntadas|guardadas))?\W*$~iu', $texto) === 1) {
            return $this->ultimas();
        }

        if (($busqueda = self::busqueda($texto)) !== null) {
            return $this->buscar($busqueda);
        }

        if ($admitePrefijo && ($contenido = self::sinPrefijo($texto)) !== null) {
            return $contenido === ''
                ? '📝 ¿Qué apunto? Dímelo seguido: «nota llamar al del taller».'
                : $this->guardar($chatId, $messageId, $contenido, $editado);
        }

        return null;
    }

    /** «Busca la nota del taller» → «del taller». Null si no pide buscar notas; '' si no dice qué. */
    public static function busqueda(string $texto): ?string
    {
        $busca    = '(?:b[uú]sca(?:me|r)?|encuentra(?:me)?|encontrar)';
        $patrones = [
            '~^/notas(?:@\w+)?\s+(.+)$~isu',
            "~^\W*{$busca}\s+(?:(?:en|entre)\s+)?(?:(?:la|las|mi|mis|una|alguna)\s+)*(?:notas?|ideas?)\b(.*)$~isu",
            "~^\W*{$busca}\s+(.+?)\s+(?:en|entre)\s+(?:(?:las|mis)\s+)*(?:notas|ideas)\W*$~isu",
            '~^\W*(?:dime|dame|ver|ens[eé][ñn]ame|mu[eé]strame|qu[eé]|mis)\s+(?:(?:las|mis)\s+)*(?:notas|ideas)\s+(?:tengo\s+)?((?:sobre|del?|con)\s.+)$~isu',
        ];
        foreach ($patrones as $p) {
            if (preg_match($p, trim($texto), $m) === 1) {
                return trim($m[1]);
            }
        }

        return null;
    }

    /** «Idea: un diorama» → «un diorama». Null si no empieza así. */
    public static function sinPrefijo(string $texto): ?string
    {
        $patron = '~^[^\p{L}\p{N}]*(?:(?:ap[uú]nta(?:me)?|an[oó]ta(?:me)?|toma|guarda(?:me)?)\s+)?(?:(?:una|esta|la)\s+)?(?:nota|idea)\b(?:\s+que\b)?[\s:.,;–—-]*(.*)$~isu';

        return preg_match($patron, trim($texto), $m) === 1 ? trim($m[1]) : null;
    }

    /**
     * Merece guardarse aunque el bot no sepa qué es: una pregunta o un «vale»
     * sueltos no son algo que apuntar.
     */
    public static function pareceNota(string $texto): bool
    {
        return preg_match_all('/[\p{L}\p{N}]+/u', $texto) >= 3
            && preg_match('/\?\s*$|^\W*(?:¿|(?:qué|cuál(?:es)?|cuándo|cuánt[oa]s?|dónde|cómo|quién)\s)/iu', $texto) !== 1;
    }

    public function guardar(int $chatId, ?int $messageId, string $texto, bool $editado = false): string
    {
        $previa = $editado ? $this->porMensaje($chatId, $messageId) : null;
        if ($previa !== null) {
            $this->notas->update($previa['id'], ['texto' => $texto]);

            return "📝 Nota #{$previa['id']} corregida.";
        }
        $id = $this->notas->insert(['texto' => $texto, 'chat_id' => $chatId, 'message_id' => $messageId], true);

        return "📝 Nota #{$id} guardada.\n" . site_url("notas/{$id}") . "\n\nResponde a este mensaje para añadir algo, «hecha» si ya está, «tarea» para convertirla en tarea o «borra» para archivarla.";
    }

    /** Nota a la que se responde: la confirmación del bot o el mensaje con el que se apuntó. */
    private function citada(int $chatId, array $citado): ?int
    {
        if (! empty($citado['from']['is_bot'])) {
            return preg_match('/^(?:📝|➕) Nota #(\d+)/mu', (string) ($citado['text'] ?? ''), $m) === 1 ? (int) $m[1] : null;
        }
        $nota = $this->porMensaje($chatId, isset($citado['message_id']) ? (int) $citado['message_id'] : null);

        return $nota !== null ? (int) $nota['id'] : null;
    }

    private function porMensaje(int $chatId, ?int $messageId): ?array
    {
        return $messageId === null ? null : $this->notas->where('chat_id', $chatId)->where('message_id', $messageId)->first();
    }

    private function responder(int $id, string $texto): string
    {
        $nota = $this->notas->find($id);
        if ($nota === null) {
            return "⚠️ La nota #{$id} ya no existe.";
        }
        if (preg_match('/^\W*(?:b[oó]rra(?:la|lo|r)?|qu[ií]ta(?:la|lo|r)?|elim[ií]na(?:la|lo|r)?)\W*$/iu', $texto) === 1) {
            if (NotaModel::enArchivadas($nota)) {
                return "🗄 La nota #{$id} ya estaba archivada. Para borrarla del todo: " . site_url("notas/{$id}");
            }
            $this->notas->archivar($id);

            return "🗄 Archivada la nota #{$id}. Puedes recuperarla en " . site_url("notas/{$id}");
        }
        if (preg_match('/^\W*(?:ya\s+)?(?:est[aá]\s+)?(?:hech[ao]|terminad[ao])\W*$/iu', $texto) === 1 && $this->notas->conEstados()) {
            $this->notas->marcarHecha($id);

            return "✅ Hecha la nota #{$id}.";
        }
        // «tarea», «pásala a tareas», «tarea para hoy», «tarea nivel 2»
        if (preg_match('/^\W*(?:(?:p[aá]sala|convi[eé]rtela|hazla)\s+)?(?:(?:a|en|una)\s+)?tareas?(?:\s+(.+?))?\W*$/iu', $texto, $m) === 1
            && ($tareas = new \App\Libraries\TareasServicio())->disponible()
            && ($lista = isset($m[1]) ? (new TareasBot())->nombreALista($m[1]) : 1) !== null) {
            $tareaId = $tareas->desdeNota($nota, (int) $lista ?: 1, $lista === 'hoy');

            return $tareaId === null ? "Esa nota ya es una tarea.\n" . site_url('tareas/' . $nota['tarea_id'])
                : '☑️ La nota ya es una tarea' . ($lista === 'hoy' ? ' para hoy' : ($lista > 1 ? ', en ' . $tareas->niveles()[$lista] : '')) . ".\n" . site_url("tareas/{$tareaId}");
        }
        $anadido = self::sinPrefijo($texto) ?: $texto;
        $this->notas->update($id, ['texto' => $nota['texto'] . "\n" . $anadido]);

        return "➕ Nota #{$id} ampliada.";
    }

    private function buscar(string $q): string
    {
        $terminos = NotaModel::terminos($q);
        if ($terminos === []) {
            return '🔎 ¿Qué busco? Dímelo seguido: «busca nota taller».';
        }
        $total = $this->notas->buscar($q)->countAllResults();
        $dicho = implode(' ', $terminos);
        if ($total === 0) {
            return "🔎 Ninguna nota contiene «{$dicho}».";
        }
        $notas = $this->notas->buscar($q)->orderBy('id', 'DESC')->findAll(self::ENCONTRADAS);
        if ($total === 1) {
            // Con este encabezado se le puede responder, como a la confirmación
            return "📝 Nota #{$notas[0]['id']}" . self::estado($notas[0]) . "\n"
                . mb_strimwidth($notas[0]['texto'], 0, 3000, '…') . "\n\n" . site_url("notas/{$notas[0]['id']}");
        }
        helper('notas');
        $lineas = array_map(static fn (array $n) => '• ' . self::extracto($n['texto'], $terminos)
            . self::estado($n) . "\n" . site_url("notas/{$n['id']}"), $notas);

        return "🔎 {$total} notas con «{$dicho}»" . ($total > self::ENCONTRADAS ? ', las ' . self::ENCONTRADAS . ' últimas' : '') . "\n\n" . implode("\n\n", $lineas)
            . ($total > self::ENCONTRADAS ? "\n\nTodas: " . site_url('notas') . '?q=' . rawurlencode($dicho) : '');
    }

    private static function estado(array $n): string
    {
        return ! empty($n['hecha_at']) ? ' (hecha)' : ($n['archivada_at'] !== null ? ' (archivada)' : '');
    }

    /** Trozo de la nota en el que sale lo buscado. */
    private static function extracto(string $texto, array $terminos): string
    {
        $texto  = trim(preg_replace('/\s+/u', ' ', $texto));
        $inicio = 0;
        if (preg_match(notas_patron($terminos), $texto, $m, PREG_OFFSET_CAPTURE) === 1) {
            $pos    = mb_strlen(substr($texto, 0, $m[0][1]));
            $inicio = $pos > 110 ? $pos - 50 : 0;
        }

        return ($inicio > 0 ? '…' : '') . mb_strimwidth(mb_substr($texto, $inicio), 0, 160, '…');
    }

    private function ultimas(): string
    {
        $total = $this->notas->where('archivada_at', null)->countAllResults();
        if ($total === 0) {
            return '📝 No tienes notas. Para apuntar una: «nota llamar al del taller».';
        }
        $lineas = array_map(
            static fn (array $n) => '• ' . mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $n['texto'])), 0, 160, '…'),
            $this->notas->where('archivada_at', null)->orderBy('id', 'DESC')->findAll(self::ULTIMAS)
        );

        return '🗒 ' . ($total > self::ULTIMAS ? 'Últimas ' . self::ULTIMAS . " de {$total} notas" : "Tus notas ({$total})")
            . "\n\n" . implode("\n", $lineas) . "\n\n" . site_url('notas');
    }
}
