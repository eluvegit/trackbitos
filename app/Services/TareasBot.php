<?php

namespace App\Services;

use App\Libraries\TareasServicio;

/**
 * Tareas desde Braintogram: añadir, ver por niveles, marcar y borrar. Las frases
 * claras se resuelven aquí sin IA; las demás llegan por ClaudeService con los datos
 * ya sacados. Los botones de los mensajes llevan «ta:acción:dato» (ver boton()).
 *
 * Una respuesta es ['texto' => string, 'botones' => filas de [texto, dato]].
 */
class TareasBot
{
    private const MAX_LISTA = 24;
    private const NUMEROS   = ['uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4];

    private TareasServicio $tareas;
    /** @var array<int, string> */
    private array $niveles;

    public function __construct()
    {
        $this->tareas = new TareasServicio();
    }

    public function disponible(): bool
    {
        return $this->tareas->disponible();
    }

    /** Null si el mensaje no va de tareas (o hace falta la IA para saberlo). */
    public function atender(int $chatId, ?array $citado, string $texto): ?array
    {
        $texto = trim($texto);

        // Responder a un mensaje de una tarea: «hecha», «borra», «para hoy», «nivel 3»…
        if (! empty($citado['from']['is_bot']) && preg_match('~/tareas/(\d+)\s*$~', trim((string) ($citado['text'] ?? '')), $m) === 1) {
            $r = $this->responder((int) $m[1], $texto);
            if ($r !== null) {
                return $r;
            }
        }

        if (preg_match('~^/tareas?(?:@\w+)?$|^\W*(?:(?:dime|dame|ver|ens[eé][ñn]ame|mu[eé]strame|qu[eé]|tengo|mis|las|lista\s+de)\s+)*tareas(?:\s+(?:tengo|pendientes|hay))*\W*$~iu', $texto) === 1) {
            return $this->menu();
        }
        if (preg_match('~^\W*(?:(?:dime|dame|ver|ens[eé][ñn]ame|mu[eé]strame|qu[eé]|cu[aá]les|son|tengo|hay|mis|las|lista\s+de)\s+)*tareas\s+(?:tengo\s+|hay\s+|son\s+)?(?:(?:para|de)\s+)?(.+?)\W*$~iu', $texto, $m) === 1
            && ($lista = $this->nombreALista($m[1])) !== null) {
            return $this->lista($chatId, $lista);
        }

        if (preg_match('~^\W*(b[oó]rra|elim[ií]na|qu[ií]ta|completa|termina|acaba|marca|hecha|he\s+(?:hecho|terminado|acabado))(?:me|r)?\s+(?:como\s+hecha\s+)?(?:la\s+)?tarea\s+(?:de\s+)?(.+?)(?:\s+como\s+hecha)?[\s.!]*$~iu', $texto, $m) === 1) {
            $borra = preg_match('/^(?:b|e|q)/iu', $m[1]) === 1;
            // «quita la tarea X de hoy» la saca de hoy, no la borra
            if (preg_match('/^qu/iu', $m[1]) === 1 && preg_match('/^(.+?)\s+de\s+hoy$/iu', $m[2], $q) === 1) {
                return $this->buscarY($chatId, $q[1], 'nohoy');
            }

            return $this->buscarY($chatId, $m[2], $borra ? 'borrar' : 'hecha');
        }

        if (preg_match('~^(?:/tarea(?:@\w+)?|\W*(?:(?:a[ñn][aá]de(?:me)?|agrega(?:me)?|ap[uú]nta(?:me)?|an[oó]ta(?:me)?|crea(?:me)?|pon(?:me)?|nueva)\s+(?:(?:una|la|como)\s+)?|una\s+)?(?:nueva\s+)?tarea)\b[\s:.,;–—-]*(.*)$~isu', $texto, $m) === 1) {
            [$titulo, $nivel, $hoy] = $this->separarLista($m[1]);

            return $titulo === ''
                ? ['texto' => '☑️ ¿Qué tarea? Dímelo seguido: «tarea para hoy llamar al taller».', 'botones' => []]
                : $this->crear($titulo, $nivel, $hoy);
        }

        return null;
    }

    public function crear(string $titulo, int $nivel = 1, bool $hoy = false): array
    {
        $id = $this->tareas->crear($titulo, $nivel, $hoy);

        return $this->ficha($id, '✅ Tarea añadida');
    }

    /** Botones con las listas y cuántas hay en cada una. */
    public function menu(): array
    {
        $c     = $this->tareas->cuentas();
        $filas = [[["☀️ Hoy ({$c['hoy']})", 'ta:l:hoy']], []];
        foreach ($this->niveles() as $n => $nombre) {
            if (count($filas[count($filas) - 1]) === 2) {
                $filas[] = [];
            }
            $filas[count($filas) - 1][] = ["{$nombre} ({$c[$n]})", "ta:l:{$n}"];
        }

        return ['texto' => '☑️ ¿Qué tareas quieres ver?', 'botones' => $filas];
    }

    public function lista(?int $chatId, string|int $lista): array
    {
        $tareas = $this->tareas->lista($lista);
        $titulo = $lista === 'hoy' ? '☀️ Hoy' : '☑️ ' . $this->niveles()[(int) $lista];
        if (! $tareas) {
            return ['texto' => $titulo . "\n\n" . ($lista === 'hoy' ? 'Nada para hoy.' : 'No hay nada pendiente.'), 'botones' => [[['☰ Otras listas', 'ta:m']]]];
        }

        $lineas = $botones = [];
        foreach (array_slice($tareas, 0, self::MAX_LISTA) as $i => $t) {
            $lineas[]  = ($i + 1) . '. ' . $this->linea($t);
            $botones[] = [(string) ($i + 1), 'ta:v:' . $t['id']];
        }
        if ($chatId !== null) {
            cache()->save('braintogram_tareas_' . $chatId, array_column($tareas, 'id'), 86400); // para «borra la tarea 2»
        }
        $sobran = count($tareas) - count($lineas);

        return [
            'texto'   => "{$titulo} (" . count($tareas) . ")\n\n" . implode("\n", $lineas) . ($sobran > 0 ? "\n… y {$sobran} más en " . site_url('tareas') : '')
                . "\n\nPulsa un número para abrirla.",
            'botones' => [...array_chunk($botones, 6), [['☰ Otras listas', 'ta:m']]],
        ];
    }

    /** Lo de hoy en texto, para /hoy. Null si no hay nada. */
    public function hoy(?int $chatId): ?array
    {
        return $this->tareas->cuentas()['hoy'] > 0 ? $this->lista($chatId, 'hoy') : null;
    }

    /** @param 'hecha'|'borrar'|'nohoy' $accion */
    public function buscarY(?int $chatId, string $busqueda, string $accion): array
    {
        $busqueda = trim($busqueda, " \t\n.,;:!«»\"'");
        $numero   = self::NUMEROS[mb_strtolower($busqueda)] ?? (ctype_digit($busqueda) ? (int) $busqueda : null);
        if ($numero !== null) {
            $id = $chatId !== null ? (int) ((cache('braintogram_tareas_' . $chatId) ?: [])[$numero - 1] ?? 0) : 0;

            return $id && $this->tareas->una($id) ? $this->aplicar($id, $accion)
                : ['texto' => "🤔 No sé cuál es la {$numero}. Pídeme antes la lista o dime su nombre.", 'botones' => []];
        }

        $halladas = $this->buscar($busqueda);
        if (! $halladas) {
            return ['texto' => "🔍 No encuentro ninguna tarea pendiente con «{$busqueda}».", 'botones' => [[['☰ Ver tareas', 'ta:m']]]];
        }
        if (count($halladas) === 1) {
            return $this->aplicar((int) $halladas[0]['id'], $accion);
        }
        $codigo = ['hecha' => 'h', 'borrar' => 'b', 'nohoy' => 'n'][$accion];

        return [
            'texto'   => '🤔 Hay varias. ¿Cuál?',
            'botones' => array_map(static fn (array $t) => [[mb_strimwidth($t['titulo'], 0, 50, '…'), "ta:{$codigo}:{$t['id']}"]], array_slice($halladas, 0, 8)),
        ];
    }

    /**
     * Pulsación de un botón. Null si no es de tareas. 'aviso' es lo que sale un
     * momento sobre el chat; el mensaje del botón se cambia por 'texto' y 'botones'.
     */
    public function boton(?int $chatId, string $dato): ?array
    {
        if (preg_match('/^ta:([a-z]+)(?::(\w+))?(?::(\w+))?$/', $dato, $m) !== 1) {
            return null;
        }
        $id = (int) ($m[2] ?? 0);
        if ($m[1] === 'm') {
            return $this->menu();
        }
        if ($m[1] === 'l') {
            return $this->lista($chatId, ($m[2] ?? '') === 'hoy' ? 'hoy' : max(1, min(4, $id)));
        }
        if ($m[1] === 'r') {
            $this->tareas->restaurar($id);

            return $this->tareas->una($id) ? $this->ficha($id, '↩️ Recuperada') : ['texto' => 'Esa tarea ya no existe.', 'botones' => []];
        }
        if ($this->tareas->una($id) === null) {
            return ['texto' => 'Esa tarea ya no existe.', 'botones' => [[['☰ Ver tareas', 'ta:m']]]];
        }

        switch ($m[1]) {
            case 'h': return $this->aplicar($id, 'hecha');
            case 'b': return $this->aplicar($id, 'borrar');
            case 'n': return $this->aplicar($id, 'nohoy');
            case 'p': $this->tareas->cambiar($id, ['hecha' => false]); return $this->ficha($id, '↩️ Pendiente otra vez');
            case 's': $this->tareas->cambiar($id, ['hoy' => true]); return $this->ficha($id, '☀️ Para hoy');
            case 'k': $this->tareas->cambiar($id, ['nivel' => (int) ($m[3] ?? 1), 'hoy' => false]); return $this->ficha($id, 'Movida');
            case 'z': return $this->ficha($id, '⏰ Te aviso ' . self::cuando($this->tareas->posponer($id, ($m[3] ?? '') === 'manana' ? 'manana' : '1h')));
            case 'x': return $this->elegirNivel($id);
            default:  return $this->ficha($id);
        }
    }

    /** Mensaje de un aviso que acaba de llegar a su hora. */
    public function avisoDe(array $t): array
    {
        return [
            'texto'   => "🔔 {$t['titulo']}\n\n" . site_url("tareas/{$t['id']}"),
            'botones' => array_values(array_filter([
                [['✅ Hecha', "ta:h:{$t['id']}"], ...($t['hoy_desde'] ? [] : [['☀️ Para hoy', "ta:s:{$t['id']}"]])],
                [['⏰ En 1 hora', "ta:z:{$t['id']}:1h"], ['⏰ Mañana', "ta:z:{$t['id']}:manana"]],
            ])),
        ];
    }

    // ---------------------------------------------------------------- interno

    private function ficha(int $id, string $cabecera = ''): array
    {
        $t      = $this->tareas->una($id);
        $lineas = [];
        foreach ($this->tareas->pasosDe($id) as $p) {
            $lineas[] = ($p['hecho_at'] ? '☑ ' : '☐ ') . $p['texto'];
        }
        $dias  = TareasServicio::dias($t);
        $datos = [$t['hoy_desde'] ? '☀️ Hoy' . ($dias ? " +{$dias}" : '') : $this->niveles()[(int) $t['nivel']]];
        if ($t['avisar_at'] && ! $t['avisada_at']) {
            $datos[] = '⏰ ' . self::cuando($t['avisar_at']);
        }

        // Telegram no admite más de 4096 caracteres
        $texto = ($cabecera !== '' ? "{$cabecera}\n\n" : '') . ($t['estrella'] ? '⭐ ' : '') . $t['titulo'] . "\n" . implode(' · ', $datos)
            . ($lineas ? "\n\n" . mb_strimwidth(implode("\n", $lineas), 0, 1500, '…') : '')
            . ($t['notas'] ? "\n\n" . mb_strimwidth($t['notas'], 0, 1500, '…') : '');

        return [
            'texto'   => $texto . "\n\n" . site_url("tareas/{$id}"),
            'botones' => $t['hecha_at'] ? [[['↩️ No está hecha', "ta:p:{$id}"]]] : [
                [['✅ Hecha', "ta:h:{$id}"], $t['hoy_desde'] ? ['Quitar de hoy', "ta:n:{$id}"] : ['☀️ Para hoy', "ta:s:{$id}"]],
                [['↔️ Mover', "ta:x:{$id}"], ['🗑 Borrar', "ta:b:{$id}"]],
                [['☰ Ver la lista', 'ta:l:' . ($t['hoy_desde'] ? 'hoy' : $t['nivel'])]],
            ],
        ];
    }

    private function elegirNivel(int $id): array
    {
        $botones = [];
        foreach ($this->niveles() as $n => $nombre) {
            $botones[] = [$nombre, "ta:k:{$id}:{$n}"];
        }

        return ['texto' => '↔️ ¿A qué nivel va «' . $this->tareas->una($id)['titulo'] . '»?', 'botones' => [...array_chunk($botones, 2), [['Cancelar', "ta:v:{$id}"]]]];
    }

    private function aplicar(int $id, string $accion): array
    {
        $t = $this->tareas->una($id);
        if ($accion === 'borrar') {
            $this->tareas->borrar($id);

            return ['texto' => "🗑 Borrada: {$t['titulo']}", 'botones' => [[['↩️ Deshacer', "ta:r:{$id}"]]]];
        }
        if ($accion === 'nohoy') {
            $this->tareas->cambiar($id, ['hoy' => false]);

            return $this->ficha($id, 'Fuera de hoy');
        }
        $this->tareas->cambiar($id, ['hecha' => true]);

        return ['texto' => "✅ Hecha: {$t['titulo']}", 'botones' => [[['↩️ Deshacer', "ta:p:{$id}"], ['☰ Ver la lista', 'ta:l:' . ($t['hoy_desde'] ? 'hoy' : $t['nivel'])]]]];
    }

    /** Respuesta citando el mensaje de una tarea. Null si no dice nada que se entienda. */
    private function responder(int $id, string $texto): ?array
    {
        if ($this->tareas->una($id) === null) {
            return ['texto' => 'Esa tarea ya no existe.', 'botones' => []];
        }
        if (preg_match('/^\W*(?:b[oó]rra(?:la|r)?|elim[ií]na(?:la|r)?|qu[ií]ta(?:la|r)?)\W*$/iu', $texto) === 1) {
            return $this->aplicar($id, 'borrar');
        }
        if (preg_match('/^\W*(?:ya\s+)?(?:est[aá]\s+)?(?:hech[ao]|list[ao]|terminad[ao]|completad[ao])\W*$/iu', $texto) === 1) {
            return $this->aplicar($id, 'hecha');
        }
        $lista = $this->nombreALista(trim((string) preg_replace('/^\W*(?:p[aá]sala|mu[eé]vela|ponla)\s+/iu', '', $texto)));
        if ($lista === null) {
            return null;
        }
        $this->tareas->cambiar($id, $lista === 'hoy' ? ['hoy' => true] : ['nivel' => $lista, 'hoy' => false]);

        return $this->ficha($id, $lista === 'hoy' ? '☀️ Para hoy' : 'Movida');
    }

    /** Pendientes cuyo título tiene todas las palabras. Si una coincide entera, solo esa. */
    private function buscar(string $busqueda): array
    {
        $limpia   = self::normal($busqueda);
        $palabras = array_filter(explode(' ', $limpia), static fn (string $p) => ! in_array($p, ['', 'de', 'del', 'la', 'el', 'los', 'las', 'lo', 'al', 'a'], true));
        if (! $palabras) {
            return [];
        }
        $todas = array_merge($this->tareas->lista('hoy'), ...array_map(fn (int $n) => $this->tareas->lista($n), array_keys(TareasServicio::NIVELES)));
        $exactas = array_values(array_filter($todas, static fn (array $t) => self::normal($t['titulo']) === $limpia));

        return $exactas ?: array_values(array_filter($todas, static function (array $t) use ($palabras) {
            $titulo = self::normal($t['titulo']);
            foreach ($palabras as $p) {
                if (! str_contains($titulo, $p)) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * «para hoy llamar al taller» o «llamar al taller, nivel 3» → [título, nivel, hoy].
     * Solo al principio o al final: en medio es parte de la tarea.
     *
     * @return array{0: string, 1: int, 2: bool}
     */
    private function separarLista(string $texto): array
    {
        $texto = trim($texto);
        $nivel = 1;
        $hoy   = false;
        for ($i = 0; $i < 2; $i++) { // pueden venir las dos: «para hoy de nivel 2 …»
            if (preg_match('~^(para\s+hoy|(?:(?:de|del|en|en\s+el|al)\s+)?nivel\s+(?:[1-4]|uno|dos|tres|cuatro))\b[\s:.,;–—-]*(.*)$~isu', $texto, $m) === 1) {
                [$lista, $resto] = [$m[1], $m[2]];
            } elseif (preg_match('~^(.*\S)[\s,.;:–—-]+(para\s+hoy|(?:(?:de|del|en|en\s+el|al)\s+)?nivel\s+(?:[1-4]|uno|dos|tres|cuatro))[\s.!]*$~isu', $texto, $m) === 1) {
                [$lista, $resto] = [$m[2], $m[1]];
            } else {
                break;
            }
            $l = $this->nombreALista($lista);
            $l === 'hoy' ? $hoy = true : $nivel = (int) $l;
            $texto = trim($resto);
        }
        // La transcripción de un audio pone punto final
        return [preg_replace('/(?<!\.)\.$/u', '', rtrim($texto, " ,;:-")), $nivel, $hoy];
    }

    /** «hoy», «para hoy», «nivel dos», «2» o el nombre que le hayas puesto al nivel. */
    public function nombreALista(string $texto): string|int|null
    {
        $t = trim((string) preg_replace('/^(?:para|de|del|en|al|a)\s+(?:el\s+)?/u', '', self::normal($texto)));
        if ($t === 'hoy') {
            return 'hoy';
        }
        if (preg_match('/^(?:nivel\s+)?([1-4]|uno|dos|tres|cuatro)$/', $t, $m) === 1) {
            return self::NUMEROS[$m[1]] ?? (int) $m[1];
        }
        foreach ($this->niveles() as $n => $nombre) {
            if (self::normal($nombre) === $t) {
                return $n;
            }
        }

        return null;
    }

    private function linea(array $t): string
    {
        $dias = TareasServicio::dias($t);

        return ($t['estrella'] ? '⭐ ' : '') . mb_strimwidth($t['titulo'], 0, 120, '…') . ($dias ? " (+{$dias})" : '')
            . ($t['avisar_at'] && ! $t['avisada_at'] ? ' ⏰ ' . self::cuando($t['avisar_at']) : '');
    }

    private function niveles(): array
    {
        return $this->niveles ??= $this->tareas->niveles();
    }

    private static function cuando(string $fecha): string
    {
        $dia = substr($fecha, 0, 10);

        return ($dia === date('Y-m-d') ? 'hoy' : ($dia === date('Y-m-d', strtotime('+1 day')) ? 'mañana' : 'el ' . date('d/m', strtotime($fecha))))
            . ' a las ' . substr($fecha, 11, 5);
    }

    private static function normal(string $s): string
    {
        $s = strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s));
    }
}
