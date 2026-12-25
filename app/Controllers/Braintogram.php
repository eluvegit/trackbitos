<?php

namespace App\Controllers;

use App\Models\BraintogramMensajeModel;
use App\Models\CompraCompradoModel;
use App\Models\CompraFaltanteModel;
use App\Models\RecordatorioModel;
use App\Services\EnlacesEntrada;
use App\Services\EnlacesPropuestas;
use App\Services\InspiracionServicio;
use App\Services\TelegramService;
use App\Services\TranscripcionService;

class Braintogram extends BaseController
{
    protected BraintogramMensajeModel $model;

    /** Rate limit simple por chat_id: máximo de mensajes... */
    private const RATE_LIMIT_MAX = 20;
    /** Las imágenes llegan de una en una aunque sean un álbum: cupo propio, más amplio. */
    private const RATE_LIMIT_MAX_IMAGENES = 120;
    /** ...dentro de esta ventana en segundos. */
    private const RATE_LIMIT_WINDOW = 60;
    private const AUDIO_MAX_SEGUNDOS = 300;
    private const PIDE_CONFIRMAR = 'Responde «sí» a este mensaje para confirmarlo.';
    private const NO_ENTENDIDO = '🤔 No he entendido la petición. Prueba a decírmelo de otra forma.';

    public function __construct()
    {
        $this->model = new BraintogramMensajeModel();
    }

    /**
     * Endpoint público que Telegram llama por POST con cada update (setWebhook).
     * No lleva filtro 'auth' -> Telegram no puede loguearse. En su lugar hay tres
     * verificaciones en cadena, en este orden, antes de que pueda llegar a
     * dispararse cualquier llamada a la IA:
     *   1) secret_token del webhook (cabecera X-Telegram-Bot-Api-Secret-Token)
     *   2) chat_id autorizado (whitelist en braintogram.chatIdsAutorizados)
     *   3) rate limit simple por chat_id
     * Todo intento se guarda igual, pase o no las verificaciones, para poder
     * ver en el log quién está llamando a la URL y por qué se ha cortado.
     */
    public function webhook()
    {
        $raw  = $this->request->getBody() ?: '';
        $data = json_decode($raw, true);

        $secretEsperado = env('braintogram.webhookSecret');
        $secretRecibido = $this->request->getHeaderLine('X-Telegram-Bot-Api-Secret-Token');
        $secretValido   = $secretEsperado ? hash_equals((string) $secretEsperado, (string) $secretRecibido) : null;

        $parsed = $this->parseUpdate(is_array($data) ? $data : null);
        $chatId = $parsed['chat_id'];

        // Telegram reintenta si tardamos en contestar (guardar un enlace lee su
        // web y llama a la IA): un update_id ya visto no se vuelve a procesar.
        $repetido = $parsed['update_id'] !== null
            && $this->model->where('update_id', $parsed['update_id'])
                ->where('(secret_valido IS NULL OR secret_valido = 1)', null, false)
                ->where('(chat_autorizado IS NULL OR chat_autorizado = 1)', null, false)
                ->where('(rate_limited IS NULL OR rate_limited = 0)', null, false)
                ->countAllResults() > 0;

        // 2) chat_id autorizado: se calcula siempre (es barato) aunque el
        // secret ya haya fallado, para poder ver en el log si habría pasado.
        $chatAutorizado = $this->chatAutorizado($chatId);

        // 1) secret_token: si está configurado y no coincide, se corta aquí.
        $bloqueadoPorSecret = $secretEsperado && $secretValido === false;

        // 3) rate limit: solo se evalúa (y solo consume cupo) si ya se superaron
        // las dos verificaciones anteriores, respetando el orden pedido.
        $rateLimited = null;
        if (!$bloqueadoPorSecret && $chatAutorizado !== false && $chatId !== null) {
            $rateLimited = $this->dentroDeLimite((int) $chatId, $this->imagenDelUpdate($data) !== null) ? 0 : 1;
        }

        $logId = $this->model->insert([
            'update_id'       => $parsed['update_id'],
            'tipo'            => $parsed['tipo'],
            'chat_id'         => $chatId,
            'chat_type'       => $parsed['chat_type'],
            'from_id'         => $parsed['from_id'],
            'from_username'   => $parsed['from_username'],
            'from_nombre'     => $parsed['from_nombre'],
            'texto'           => $parsed['texto'],
            'fecha_telegram'  => $parsed['fecha_telegram'],
            'ip_origen'       => $this->request->getIPAddress(),
            'secret_valido'   => $secretValido,
            'chat_autorizado' => $chatAutorizado,
            'rate_limited'    => $rateLimited,
            'raw_json'        => $raw,
        ]);

        if ($bloqueadoPorSecret) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }

        if ($chatAutorizado === false) {
            // Chat no autorizado: se responde 200 para que Telegram no reintente,
            // pero no se sigue procesando (no hay llamada a IA para este chat).
            return $this->response->setStatusCode(200)->setBody('OK');
        }

        if ($rateLimited === 1) {
            // Mismo criterio: 200 para cortar reintentos, sin seguir procesando.
            return $this->response->setStatusCode(200)->setBody('OK');
        }

        if ($repetido) {
            return $this->response->setStatusCode(200)->setBody('OK');
        }

        $mensaje = is_array($data) ? ($data['message'] ?? $data['channel_post'] ?? null) : null;
        $urls    = is_array($mensaje) ? EnlacesEntrada::urlsDeMensaje($mensaje) : [];

        $audio = $chatId !== null && trim((string) $parsed['texto']) === '' ? ($mensaje['voice'] ?? $mensaje['audio'] ?? null) : null;
        $eco   = '';
        if (is_array($audio)) {
            try {
                $parsed['texto'] = $this->transcribirAudio($audio);
            } catch (\RuntimeException $e) {
                $this->enviarMensajeTelegram((int) $chatId, '⚠️ No he podido con el audio. ' . $e->getMessage(), false);

                return $this->response->setStatusCode(200)->setBody('OK');
            }
            $this->model->update($logId, ['texto' => $parsed['texto']]);
            $eco = "🎤 «{$parsed['texto']}»\n\n";
        }

        // Imágenes: a Inspiración, y la IA las clasifica. Si el pie lleva
        // enlaces, son la fuente de la imagen y además entran en Enlaces.
        if ($this->imagenDelUpdate($data) !== null && (new InspiracionServicio())->disponible()) {
            // (editar el pie de una foto no vuelve a guardar nada)
            if (is_array($mensaje) && $chatId !== null) {
                $respuesta = $this->guardarImagen($mensaje, $urls);
                if ($respuesta !== null) {
                    $this->enviarMensajeTelegram((int) $chatId, $respuesta, false);
                }
            }
            if (!$urls) {
                return $this->response->setStatusCode(200)->setBody('OK');
            }
        }

        // Enlaces: todo mensaje con URL va a Enlaces y pasa por la rueda
        // (leer web → título/categorías/etiquetas con IA → Descubre).
        if ($urls) {
            if ($chatId !== null) {
                $this->enviarMensajeTelegram((int) $chatId, $this->guardarEnlaces($mensaje, $urls, $parsed['fecha_telegram']), false);
            }
            return $this->response->setStatusCode(200)->setBody('OK');
        }
        // Responder (sin enlace) a un mensaje con enlace —el tuyo o la
        // confirmación del bot— = nota para ese enlace.
        $citado     = is_array($mensaje['reply_to_message'] ?? null) ? $mensaje['reply_to_message'] : null;
        $urlsCitado = $citado ? EnlacesEntrada::urlsDeMensaje($citado) : [];
        $nota       = trim((string) ($parsed['texto'] ?? ''));
        // Lo mismo respondiendo a una imagen o a su confirmación.
        $imagenes = $citado && $nota !== '' ? $this->imagenesCitadas($citado) : [];
        if ($imagenes) {
            if ($chatId !== null) {
                $this->enviarMensajeTelegram((int) $chatId, $eco . $this->anotarImagenes($imagenes, $nota), false);
            }
            return $this->response->setStatusCode(200)->setBody('OK');
        }
        if ($urlsCitado && $nota !== '') {
            if ($chatId !== null) {
                $this->enviarMensajeTelegram((int) $chatId, $eco . $this->guardarEnlaces($citado, $urlsCitado, $parsed['fecha_telegram'], $nota), false);
            }
            return $this->response->setStatusCode(200)->setBody('OK');
        }
        if (in_array($parsed['tipo'], ['edited_message', 'edited_channel_post'], true) && EnlacesEntrada::urlsDeMensaje($data[$parsed['tipo']] ?? [])) {
            return $this->response->setStatusCode(200)->setBody('OK'); // editar un mensaje con enlace no lo vuelve a guardar
        }

        // A partir de aquí: secret válido + chat autorizado + dentro del rate
        // limit. Aquí es donde más adelante se llamará a la IA para generar
        // la respuesta real; de momento solo hay una regla fija ("lista de
        // la compra" -> faltantes de Mercadona) y NO_ENTENDIDO por defecto,
        // para validar que el ida-y-vuelta con Telegram funciona.
        if ($chatId !== null) {
            $confirmado = $this->ordenConfirmada($citado, $nota);
            try {
                $respuesta = $confirmado !== null
                    ? $this->generarRespuesta($confirmado)
                    : $this->atenderSalida($citado, $nota, (int) $chatId)
                        ?? $this->generarRespuesta($parsed['texto'], $eco !== '', (int) $chatId);
            } catch (\Throwable $e) {
                log_message('error', 'Braintogram: {e}', ['e' => (string) $e]);
                $detalle = $chatAutorizado === true ? "\n" . mb_substr($e->getMessage(), 0, 300) . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')' : '';
                $this->enviarMensajeTelegram((int) $chatId, '⚠️ Ha fallado algo por dentro y no he podido contestar.' . $detalle, false);

                return $this->response->setStatusCode(200)->setBody('OK');
            }
            $mensajes = is_array($respuesta) ? $respuesta : [['texto' => $respuesta, 'foto' => null]];
            foreach ($mensajes as $i => $m) {
                $texto = ($i === 0 && $confirmado === null ? $eco : '') . $m['texto'];
                if ($m['foto'] === null || !(new TelegramService())->enviarFoto((int) $chatId, $m['foto'], $texto)) {
                    $this->enviarMensajeTelegram((int) $chatId, $texto);
                }
            }
        }

        return $this->response->setStatusCode(200)->setBody('OK');
    }

    /** Máximo de enlaces de un mismo mensaje que se preparan al momento; el resto, la próxima tanda. */
    private const ENLACES_AL_MOMENTO = 5;

    /**
     * Guarda en Enlaces las URLs del mensaje (lo demás que se escribió va a
     * Notas, y la IA lo lee) y les pasa la rueda al momento, para contestar con
     * el título y la categoría que han quedado. Lo que no dé tiempo o falle se
     * queda sin título y lo recoge la próxima tanda (página o enlaces:preparar).
     *
     * Con $nota es una respuesta a un mensaje con enlace: la nota se añade a
     * los que ya existían (y, si lo de la IA no estaba confirmado, se rehace
     * con esa pista); los que no existían se guardan con ella.
     *
     * Cada línea de la respuesta lleva la URL: así se puede responder también
     * a la confirmación del bot para añadir una nota.
     *
     * @param list<string> $urls
     */
    private function guardarEnlaces(array $mensaje, array $urls, ?string $fechaTelegram, ?string $nota = null): string
    {
        set_time_limit(180);
        ignore_user_abort(true);

        $entrada = new EnlacesEntrada();
        $prop    = new EnlacesPropuestas();
        $notas   = $nota ?? EnlacesEntrada::notasDeMensaje($mensaje, $urls);
        $fecha   = $fechaTelegram ? substr($fechaTelegram, 0, 10) : null;
        $lineas  = [];
        $alMomento = 0;

        foreach ($urls as $url) {
            $r = $entrada->guardar($url, $fecha, $notas);
            if ($r['estado'] === 'imagen') {
                $lineas[] = $this->guardarImagenDeEnlace($r['url'], $notas);
                continue;
            }
            if ($r['estado'] === 'error') {
                $lineas[] = "⚠️ No pude guardarlo: {$r['url']}";
                continue;
            }
            if ($r['estado'] === 'duplicado' && $nota === null) {
                $titulo   = trim((string) (db_connect()->table('enlaces_items')->select('titulo')->where('id', $r['id'])->get()->getRow()?->titulo ?? ''));
                $lineas[] = '↩️ Ya lo tenías: ' . ($titulo !== '' ? "«{$titulo}»\n   {$r['url']}" : $r['url']);
                continue;
            }

            if (++$alMomento > self::ENLACES_AL_MOMENTO) {
                $lineas[] = ($r['estado'] === 'duplicado' ? '📝 Nota añadida' : '🔗 Guardado') . ": {$r['url']} (la IA lo prepara en la próxima tanda)";
                continue;
            }
            $p = $r['estado'] === 'duplicado' ? $prop->anadirNota($r['id'], $nota) : $prop->prepararUno($r['id']);
            $icono = $r['estado'] === 'duplicado' ? '📝 Nota añadida a ' : '🔗 ';
            if (trim($p['titulo']) === '') {
                $lineas[] = "{$icono}{$r['url']}\n   La IA le pondrá título en la próxima tanda.";
                continue;
            }
            $linea = "{$icono}«{$p['titulo']}»\n   {$r['url']}";
            if ($r['estado'] === 'duplicado' && empty($p['rehecho'])) {
                $lineas[] = $linea; // ya estaba confirmado: solo la nota
                continue;
            }
            if ($p['categorias']) {
                $linea .= "\n   📂 " . implode(', ', $p['categorias']);
            }
            if ($p['etiquetas']) {
                $linea .= "\n   🏷 " . implode(', ', $p['etiquetas']);
            }
            $lineas[] = $linea;
        }

        $pie = $alMomento > 0
            ? "\n\nResponde a este mensaje para añadir una nota.\nRevisar: " . site_url('enlaces/revision/filas')
            : '';

        return implode("\n\n", $lineas) . $pie;
    }

    /** Imagen del update (mensaje nuevo o editado), o null. */
    private function imagenDelUpdate($data): ?array
    {
        if (!is_array($data)) {
            return null;
        }
        $m = $data['message'] ?? $data['channel_post'] ?? $data['edited_message'] ?? $data['edited_channel_post'] ?? null;

        return is_array($m) ? InspiracionServicio::imagenDeMensaje($m) : null;
    }

    /**
     * Guarda en Inspiración la imagen del mensaje, la clasifica y devuelve la
     * confirmación. Un álbum llega como un mensaje por foto, casi a la vez:
     * cada petición guarda la suya y solo contesta la última que llegó (null
     * en las demás), cuando las otras han terminado.
     */
    private function guardarImagen(array $mensaje, array $urls): ?string
    {
        set_time_limit(180);
        ignore_user_abort(true);

        $ins   = new InspiracionServicio();
        $nota  = EnlacesEntrada::notasDeMensaje($mensaje, $urls);
        $album = isset($mensaje['media_group_id']) ? (string) $mensaje['media_group_id'] : null;

        if ($album !== null) {
            sleep(2); // que dé tiempo a que lleguen todas
            // El pie del álbum viene solo en una de las fotos: vale para todas
            foreach ($nota === '' && !$urls ? $this->mensajesDelAlbum($album) : [] as $m) {
                $u = EnlacesEntrada::urlsDeMensaje($m);
                $n = EnlacesEntrada::notasDeMensaje($m, $u);
                if ($n !== '' || $u) {
                    [$nota, $urls] = [$n, $u];
                    break;
                }
            }
        }

        $error = null;
        try {
            $r = $ins->guardarDeMensaje($mensaje, $nota, $urls[0] ?? null);
            if ($r['estado'] === 'nueva') {
                $this->clasificarImagen($ins, $r['id']);
            }
        } catch (\RuntimeException $e) {
            $error = $e->getMessage();
        }

        if ($album === null) {
            if ($error !== null) {
                return "⚠️ No he podido guardar la imagen. {$error}";
            }

            return ($r['estado'] === 'duplicada' ? "↩️ Ya la tenías:\n" : '') . $this->textoImagenes([$r['id']]);
        }

        // Álbum: ¿soy la última que llegó?
        $mensajes = $this->mensajesDelAlbum($album);
        $ultimo   = $mensajes ? end($mensajes) : $mensaje;
        if (($ultimo['message_id'] ?? null) !== ($mensaje['message_id'] ?? null)) {
            return null;
        }
        $db = db_connect();
        for ($i = 0; $i < 20 && $db->table('inspiracion_imagenes')->where('telegram_album', $album)->where('borrada_at', null)->where('estado', 'pendiente')->countAllResults() > 0; $i++) {
            sleep(2);
        }
        $ids = [];
        foreach ($mensajes as $m) {
            $id = $ins->porTelegram(InspiracionServicio::imagenDeMensaje($m)['unico']);
            if ($id !== null) {
                $ids[$id] = $id;
            }
        }
        $faltan = count($mensajes) - count($ids);
        $partes = $ids ? [$this->textoImagenes(array_values($ids))] : [];
        if ($faltan > 0) {
            $partes[] = "⚠️ No he podido guardar {$faltan} de " . count($mensajes) . '. ' . ($error ?? '');
        }

        return implode("\n\n", $partes);
    }

    /** Mensajes con imagen de un álbum que ya han llegado, por orden de llegada. */
    private function mensajesDelAlbum(string $album): array
    {
        $filas = (new BraintogramMensajeModel())->select('raw_json')->like('raw_json', '"' . $album . '"')
            ->where('created_at >', date('Y-m-d H:i:s', time() - 900))->orderBy('id')->findAll();
        $sal = [];
        foreach ($filas as $f) {
            $d = json_decode((string) $f['raw_json'], true);
            $m = $d['message'] ?? $d['channel_post'] ?? null;
            if (is_array($m) && (string) ($m['media_group_id'] ?? '') === $album && InspiracionServicio::imagenDeMensaje($m)) {
                $sal[(int) ($m['message_id'] ?? 0)] = $m; // sin repetir si Telegram lo reintentó
            }
        }

        return array_values($sal);
    }

    /** Si la IA falla, la imagen se queda guardada y la recoge la galería. */
    private function clasificarImagen(InspiracionServicio $ins, int $id): void
    {
        try {
            $ins->clasificar($id);
        } catch (\RuntimeException $e) {
            log_message('error', 'Braintogram: imagen #{id} sin clasificar: {m}', ['id' => $id, 'm' => $e->getMessage()]);
        }
    }

    /** Un enlace directo a una imagen (…/foto.jpg) se guarda como imagen. */
    private function guardarImagenDeEnlace(string $url, string $nota): string
    {
        $ins = new InspiracionServicio();
        if (!$ins->disponible()) {
            return "🖼 Es una imagen, no la guardo: {$url}";
        }
        try {
            $bytes = (new \App\Services\EnlacesInfoService())->descargarImagen($url, InspiracionServicio::MAX_BYTES);
            $r     = $ins->guardar($bytes, ['nota' => $nota, 'fuente_url' => $url, 'origen' => 'enlace']);
        } catch (\RuntimeException $e) {
            return "⚠️ No he podido guardar la imagen {$url}\n   {$e->getMessage()}";
        }
        if ($r['estado'] === 'nueva') {
            $this->clasificarImagen($ins, $r['id']);
        }

        return ($r['estado'] === 'duplicada' ? "↩️ Ya la tenías:\n" : '') . $this->textoImagenes([$r['id']], false);
    }

    /**
     * Confirmación de una o varias imágenes. Cada una lleva su dirección en la
     * galería: así se puede responder a este mensaje para añadir una nota.
     *
     * @param list<int> $ids
     */
    private function textoImagenes(array $ids, bool $pie = true): string
    {
        $lineas = [];
        foreach ((new InspiracionServicio())->porIds($ids) as $f) {
            $l = '🖼 ' . ($f['titulo'] !== '' ? "«{$f['titulo']}»" : 'Guardada. La IA la clasificará más tarde.');
            if ($f['categorias']) {
                $l .= "\n   📂 " . implode(', ', $f['categorias']);
            }
            if ($f['etiquetas'] && count($ids) <= 4) {
                $l .= "\n   🏷 " . implode(', ', $f['etiquetas']);
            }
            $lineas[] = $l . "\n   " . site_url('inspiracion/' . $f['id']);
        }

        return implode("\n\n", $lineas) . ($pie ? "\n\nResponde a este mensaje para decirme para qué " . (count($ids) === 1 ? 'la' : 'las') . ' quieres.' : '');
    }

    /**
     * Imágenes a las que se refiere un mensaje: su foto, o las direcciones de
     * una confirmación del bot.
     *
     * @return list<int>
     */
    private function imagenesCitadas(array $citado): array
    {
        $ins = new InspiracionServicio();
        if (!$ins->disponible()) {
            return [];
        }
        if ($f = InspiracionServicio::imagenDeMensaje($citado)) {
            $id = $ins->porTelegram($f['unico']);

            return $id !== null ? [$id] : [];
        }
        preg_match_all('~' . preg_quote(site_url('inspiracion'), '~') . '/(\d+)~', (string) ($citado['text'] ?? ''), $m);

        return array_values(array_unique(array_map('intval', $m[1])));
    }

    /** @param list<int> $ids */
    private function anotarImagenes(array $ids, string $nota): string
    {
        set_time_limit(180);
        ignore_user_abort(true);
        $ins = new InspiracionServicio();
        foreach ($ids as $id) {
            try {
                $ins->anadirNota($id, $nota);
            } catch (\RuntimeException $e) {
                log_message('error', 'Braintogram: nota en imagen #{id}: {m}', ['id' => $id, 'm' => $e->getMessage()]);
            }
        }
        $texto = $this->textoImagenes($ids, false);

        return $texto === '' ? '⚠️ Esa imagen ya no está en la galería.' : "📝 Nota añadida\n\n{$texto}";
    }

    /** @throws \RuntimeException con un mensaje para la persona */
    private function transcribirAudio(array $audio): string
    {
        if (!TranscripcionService::disponible()) {
            throw new \RuntimeException('La transcripción no está configurada en el .env.');
        }
        if ((int) ($audio['duration'] ?? 0) > self::AUDIO_MAX_SEGUNDOS) {
            throw new \RuntimeException('Dura más de 5 minutos.');
        }
        set_time_limit(180);
        ignore_user_abort(true);

        $bytes = (new TelegramService())->descargarFichero((string) ($audio['file_id'] ?? ''), TranscripcionService::MAX_BYTES);
        $texto = (new TranscripcionService())->transcribir($bytes);
        // Estos caracteres romperían el Markdown de la respuesta; « » delimitan la orden a confirmar
        $texto = trim(preg_replace('/\s+/u', ' ', str_replace(['_', '*', '`', '[', '«', '»'], ' ', $texto)));
        if ($texto === '') {
            throw new \RuntimeException('No he entendido nada.');
        }

        return $texto;
    }

    private function ordenConfirmada(?array $citado, string $nota): ?string
    {
        $texto = (string) ($citado['text'] ?? '');
        if (empty($citado['from']['is_bot'])
            || !str_contains($texto, self::PIDE_CONFIRMAR)
            || date('Y-m-d', (int) ($citado['date'] ?? 0)) !== date('Y-m-d') // «mañana» ya no sería el mismo día
            || preg_match('/^s[ií][\s.,!]*$/iu', $nota) !== 1
            || preg_match('/^🎤 «([^»]+)»/u', $texto, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /** Albarán que se enseñó en el mensaje anterior: se le puede contestar sin citarlo. */
    private ?int $salidaReciente = null;

    /**
     * Respuestas a un albarán de salida: citando su mensaje, o sin citarlo si
     * es justo lo siguiente que se escribe (después ya no, para que un «sí»
     * suelto no confirme algo viejo). Null si el mensaje no va de eso.
     */
    private function atenderSalida(?array $citado, string $nota, int $chatId): ?string
    {
        $clave    = 'braintogram_salida_' . $chatId;
        $reciente = cache($clave);
        cache()->delete($clave);

        if ($citado !== null) {
            if (empty($citado['from']['is_bot']) || preg_match('/(?:Albarán|albarán|Borrador) #(\d+)/u', (string) ($citado['text'] ?? ''), $m) !== 1) {
                return null;
            }
            $id = (int) $m[1];
        } elseif ($reciente) {
            $id = $this->salidaReciente = (int) $reciente;
        } else {
            return null;
        }

        $bot = new \App\Services\PiezaSalidaBot();
        $es  = static fn (string $palabras): bool => preg_match('/^\W*(?:' . $palabras . ')\W*$/iu', $nota) === 1;
        $texto = match (true) {
            $es('s[ií]|s[ií],? (?:confirma(?:lo)?|correcto|vale)|vale|ok|confirma(?:r|do|lo)?|correcto') => $bot->confirmar($id),
            $es('no|cancela(?:r|lo)?|desc[aá]rta(?:r|lo)?|b[oó]rra(?:r|lo)')                             => $bot->descartar($id),
            $es('deshacer|deshaz(?:lo)?')                                                               => $bot->deshacer($id),
            default                                                                                     => null,
        };
        if ($texto === null) {
            return $citado !== null ? $this->corregirSalida($id, $nota, $chatId) : null;
        }
        if (! str_starts_with($texto, '🗑')) {
            $this->recordarSalida($chatId, $id);
        }

        return $texto;
    }

    private function registrarSalida(string $texto, ?int $chatId): string
    {
        set_time_limit(180);
        ignore_user_abort(true);
        try {
            $r = (new \App\Services\PiezaSalidaBot())->crear($texto);
        } catch (\RuntimeException $e) {
            return '⚠️ No he podido preparar el albarán. ' . $e->getMessage();
        }
        $this->recordarSalida($chatId, $r['id']);

        return $r['texto'];
    }

    private function corregirSalida(?int $id, string $texto, ?int $chatId): string
    {
        if ($id === null) {
            return self::NO_ENTENDIDO;
        }
        set_time_limit(180);
        ignore_user_abort(true);
        $this->recordarSalida($chatId, $id);
        try {
            return (new \App\Services\PiezaSalidaBot())->corregir($id, $texto);
        } catch (\RuntimeException $e) {
            return "⚠️ No he podido cambiar el albarán #{$id}, sigue como estaba. " . $e->getMessage();
        }
    }

    private function recordarSalida(?int $chatId, ?int $id): void
    {
        if ($chatId !== null && $id !== null) {
            cache()->save('braintogram_salida_' . $chatId, $id, HOUR);
        }
    }

    private function pedirConfirmacion(array $accion): string
    {
        $input = $accion['input'];
        ['evento' => $evento, 'error' => $error] = $this->buscarEventoUnico($input['busqueda']);
        if ($error !== null) {
            return $error;
        }
        $cuando = $evento['todo_el_dia'] ? 'todo el día' : (new \DateTimeImmutable($evento['inicio']))->format('d/m H:i');
        $que    = "{$evento['titulo']} ({$cuando})";
        if ($accion['tool'] === 'borrar_evento') {
            return "🗑️ ¿Borro {$que}?\n" . self::PIDE_CONFIRMAR;
        }
        $nueva = $input['nueva_fecha'] . (isset($input['nueva_hora_inicio']) ? " a las {$input['nueva_hora_inicio']}" : '');

        return "📅 ¿Muevo {$que} al {$nueva}?\n" . self::PIDE_CONFIRMAR;
    }

    /**
     * Genera la respuesta a devolver por Telegram según el texto recibido.
     * Orden: primero el atajo fijo "lista de la compra" (no necesita IA);
     * si no, se manda a Claude para ver qué herramienta pide (crear o
     * consultar eventos); si no encaja con ninguna, el NO_ENTENDIDO por
     * defecto. Añadir una capacidad nueva es: definirla en
     * ClaudeService::herramientas() y añadir su caso aquí.
     *
     * @return string|list<array{texto:string, foto:?string}>
     */
    private function generarRespuesta(?string $texto, bool $porVoz = false, ?int $chatId = null): string|array
    {
        if ($texto === null || trim($texto) === '') {
            return self::NO_ENTENDIDO;
        }

        if (preg_match('/lista\s+de\s+la\s+compra/i', $texto) === 1) {
            return $this->textoListaCompra('Mercadona');
        }

        // Solo la frase suelta: «huecos libres mañana» es del calendario y lo decide la IA.
        if (preg_match('/^\W*(?:(?:dime|qué|que|los|hay|tengo)\s+)*huecos?\s+libres?(?:\s+(?:hay|tengo|quedan))?\W*$/iu', $texto) === 1) {
            return (new \App\Services\PiezaBuscador())->huecosLibres();
        }

        if (preg_match('/^\W*qu[eé]\s+(?:imprimo|imprimimos|(?:hay\s+que|tengo\s+que|toca|puedo)\s+imprimir)(?:\s+(?:hoy|ahora|mañana))?\W*$/iu', $texto) === 1) {
            return (new \App\Services\PiezaQueImprimir())->responder();
        }

        $accion = (new \App\Services\ClaudeService())->interpretar($texto, $this->salidaReciente !== null);
        if ($accion === null) {
            return self::NO_ENTENDIDO;
        }

        if ($porVoz && in_array($accion['tool'], ['modificar_evento', 'borrar_evento'], true)) {
            return $this->pedirConfirmacion($accion);
        }

        return match ($accion['tool']) {
            'crear_evento'            => $this->crearEventoYResponder($accion['input']),
            'consultar_eventos'       => $this->consultarEventosYResponder($accion['input']),
            'modificar_evento'        => $this->modificarEventoYResponder($accion['input']),
            'borrar_evento'           => $this->borrarEventoYResponder($accion['input']),
            'consultar_recordatorios' => $this->consultarRecordatoriosYResponder($accion['input']),
            'registrar_salida'        => $this->registrarSalida($texto, $chatId),
            'corregir_salida'         => $this->corregirSalida($this->salidaReciente, $texto, $chatId),
            'que_imprimir'            => (new \App\Services\PiezaQueImprimir())->responder(),
            'huecos_libres'           => (new \App\Services\PiezaBuscador())->huecosLibres(),
            'buscar_piezas'           => $this->buscarPiezasYResponder($accion['input']),
            default                   => self::NO_ENTENDIDO,
        };
    }

    /**
     * Crea el evento en Google Calendar a partir de los datos que extrajo
     * Claude y devuelve el texto de confirmación (o de error) para Telegram.
     * Antes de crear, avisa (sin bloquear) si ya había algo a esa hora.
     *
     * @param array{titulo: string, fecha: string, hora_inicio: string, duracion_minutos: int, descripcion: ?string} $evento
     */
    private function crearEventoYResponder(array $evento): string
    {
        try {
            $inicio = new \DateTimeImmutable(
                $evento['fecha'] . ' ' . $evento['hora_inicio'],
                new \DateTimeZone('Europe/Madrid')
            );
        } catch (\Throwable $e) {
            return '⚠️ No entendí bien la fecha/hora del evento, ¿puedes reformularlo?';
        }

        $duracion = (int) ($evento['duracion_minutos'] ?? 60);
        $fin      = $inicio->modify("+{$duracion} minutes");

        $servicio = new \App\Services\GoogleCalendarService();

        $solapados = $servicio->listarEventos($inicio, $fin);
        $aviso     = '';
        if (!empty($solapados)) {
            $nombres = implode(', ', array_map(static fn (array $e) => $e['titulo'], $solapados));
            $aviso   = "\n⚠️ Ya tenías: {$nombres} a esa hora";
        }

        $resultado = $servicio->crearEvento(
            $evento['titulo'],
            $inicio,
            $fin,
            $evento['descripcion'] ?? null
        );

        if ($resultado === null) {
            return '⚠️ No pude crear el evento en el calendario. Inténtalo de nuevo en un momento.';
        }

        return sprintf(
            "✅ Evento creado: %s\n📅 %s a las %s (%d min)%s",
            $evento['titulo'],
            $inicio->format('d/m/Y'),
            $evento['hora_inicio'],
            $duracion,
            $aviso
        );
    }

    /**
     * Consulta los eventos del rango que extrajo Claude y redacta la
     * respuesta a partir de los datos reales del calendario (no se inventa
     * nada: si Calendar no devuelve eventos, se dice explícitamente).
     *
     * @param array{fecha_desde: string, fecha_hasta: string} $params
     */
    private function consultarEventosYResponder(array $params): string
    {
        try {
            $desde = new \DateTimeImmutable($params['fecha_desde'] . ' 00:00:00', new \DateTimeZone('Europe/Madrid'));
            $hasta = new \DateTimeImmutable($params['fecha_hasta'] . ' 23:59:59', new \DateTimeZone('Europe/Madrid'));
        } catch (\Throwable $e) {
            return '⚠️ No entendí bien el rango de fechas, ¿puedes reformularlo?';
        }

        $eventos = (new \App\Services\GoogleCalendarService())->listarEventos($desde, $hasta);

        if ($eventos === null) {
            return '⚠️ No pude consultar el calendario. Inténtalo de nuevo en un momento.';
        }

        if (empty($eventos)) {
            return '📅 No tienes nada en esas fechas.';
        }

        $lineas = array_map(static function (array $e) {
            $hora = $e['todo_el_dia'] ? 'todo el día' : (new \DateTimeImmutable($e['inicio']))->format('d/m H:i');

            return "- {$e['titulo']} ({$hora})";
        }, $eventos);

        return "📅 Tienes:\n" . implode("\n", $lineas);
    }

    /**
     * Busca el evento existente por texto y le cambia la fecha/hora,
     * conservando la duración original si no se especifica una nueva.
     *
     * @param array{busqueda: string, nueva_fecha: string, nueva_hora_inicio: ?string, nueva_duracion_minutos: ?int} $params
     */
    private function modificarEventoYResponder(array $params): string
    {
        ['evento' => $evento, 'error' => $error] = $this->buscarEventoUnico($params['busqueda']);
        if ($error !== null) {
            return $error;
        }

        try {
            $inicioOriginal = new \DateTimeImmutable($evento['inicio']);
            $finOriginal    = new \DateTimeImmutable($evento['fin']);
        } catch (\Throwable $e) {
            return '⚠️ No pude leer las fechas del evento encontrado.';
        }

        $duracionOriginal = $inicioOriginal->diff($finOriginal);

        try {
            $horaNueva   = $params['nueva_hora_inicio'] ?? $inicioOriginal->format('H:i');
            $nuevoInicio = new \DateTimeImmutable(
                $params['nueva_fecha'] . ' ' . $horaNueva,
                new \DateTimeZone('Europe/Madrid')
            );
        } catch (\Throwable $e) {
            return '⚠️ No entendí bien la nueva fecha/hora, ¿puedes reformularlo?';
        }

        $nuevoFin = isset($params['nueva_duracion_minutos'])
            ? $nuevoInicio->modify('+' . (int) $params['nueva_duracion_minutos'] . ' minutes')
            : $nuevoInicio->add($duracionOriginal);

        $resultado = (new \App\Services\GoogleCalendarService())->actualizarEvento($evento['id'], $nuevoInicio, $nuevoFin);

        if ($resultado === null) {
            return '⚠️ No pude actualizar el evento. Inténtalo de nuevo en un momento.';
        }

        return sprintf(
            "✅ Evento actualizado: %s\n📅 %s a las %s",
            $evento['titulo'],
            $nuevoInicio->format('d/m/Y'),
            $nuevoInicio->format('H:i')
        );
    }

    /**
     * Busca el evento existente por texto y lo borra.
     *
     * @param array{busqueda: string} $params
     */
    private function borrarEventoYResponder(array $params): string
    {
        ['evento' => $evento, 'error' => $error] = $this->buscarEventoUnico($params['busqueda']);
        if ($error !== null) {
            return $error;
        }

        $ok = (new \App\Services\GoogleCalendarService())->borrarEvento($evento['id']);

        if (!$ok) {
            return '⚠️ No pude borrar el evento. Inténtalo de nuevo en un momento.';
        }

        return "🗑️ Evento borrado: {$evento['titulo']}";
    }

    /**
     * Consulta los recordatorios propios de Trackbitos (ITV, DNI, vacunas...)
     * — no tiene nada que ver con Google Calendar. Reutiliza la misma lógica
     * de fecha efectiva/urgencia que ya usa Recordatorios::index() y el cron
     * de resumen diario, para no duplicar el cálculo en un tercer sitio.
     *
     * @param array{filtro: ?string} $params
     */
    private function consultarRecordatoriosYResponder(array $params): string
    {
        helper('recordatorio');

        // Lista común con su estado ya calculado (incluye Coche y Lentillas).
        $recordatorios = (new \App\Libraries\RecordatorioServicio())->lista();

        $filtro = trim((string) ($params['filtro'] ?? ''));
        if ($filtro !== '') {
            $filtroNormalizado = $this->normalizarTexto($filtro);
            $recordatorios      = array_values(array_filter(
                $recordatorios,
                fn (array $r) => str_contains($this->normalizarTexto($r['titulo']), $filtroNormalizado)
                    || str_contains($this->normalizarTexto(Recordatorios::CATEGORIAS[$r['categoria']][0] ?? ''), $filtroNormalizado)
            ));
        }

        if (empty($recordatorios)) {
            return $filtro !== ''
                ? sprintf('🔍 No tienes recordatorios que coincidan con "%s".', $filtro)
                : '📋 No tienes recordatorios guardados.';
        }


        $lineas = array_map(
            static fn (array $r) => "- {$r['titulo']} ({$r['categoria_label']}) — {$r['texto']}",
            $recordatorios
        );

        return "📋 Recordatorios:\n" . implode("\n", $lineas);
    }

    /**
     * @param array{consulta: string} $params
     * @return string|list<array{texto:string, foto:?string}>
     */
    private function buscarPiezasYResponder(array $params): string|array
    {
        set_time_limit(180);
        ignore_user_abort(true);
        try {
            return (new \App\Services\PiezaBuscador())->responder(trim((string) ($params['consulta'] ?? '')));
        } catch (\RuntimeException $e) {
            return '⚠️ No he podido buscar la pieza. ' . $e->getMessage();
        }
    }

    /**
     * Minúsculas y sin tildes, para comparar texto libre sin que "vehiculo"
     * (sin tilde, como suele escribir Claude o el usuario) falle contra
     * "Vehículo" en base de datos.
     */
    private function normalizarTexto(string $texto): string
    {
        $normalizado = \Normalizer::normalize($texto, \Normalizer::FORM_D) ?: $texto;

        return mb_strtolower(preg_replace('/\p{Mn}/u', '', $normalizado));
    }

    /**
     * Busca un evento por texto libre en una ventana razonable (-1 día a
     * +180 días) y exige exactamente una coincidencia: si hay 0 o varias, no
     * adivina — devuelve un mensaje de error/aclaración listo para Telegram
     * en vez de un evento, para no arriesgarse a tocar el equivocado.
     *
     * @return array{evento: ?array, error: ?string}
     */
    private function buscarEventoUnico(string $busqueda): array
    {
        $ventanaDesde = new \DateTimeImmutable('-1 day', new \DateTimeZone('Europe/Madrid'));
        $ventanaHasta = new \DateTimeImmutable('+180 days', new \DateTimeZone('Europe/Madrid'));

        $coincidencias = (new \App\Services\GoogleCalendarService())->buscarEvento($busqueda, $ventanaDesde, $ventanaHasta);

        if ($coincidencias === null) {
            return ['evento' => null, 'error' => '⚠️ No pude consultar el calendario. Inténtalo de nuevo en un momento.'];
        }

        if (empty($coincidencias)) {
            return ['evento' => null, 'error' => sprintf('🔍 No encontré ningún evento que coincida con "%s".', $busqueda)];
        }

        if (count($coincidencias) > 1) {
            $lineas = array_map(static function (array $e) {
                $hora = $e['todo_el_dia'] ? 'todo el día' : (new \DateTimeImmutable($e['inicio']))->format('d/m H:i');

                return "- {$e['titulo']} ({$hora})";
            }, $coincidencias);

            return ['evento' => null, 'error' => "🔍 Encontré varios que coinciden, sé más concreto:\n" . implode("\n", $lineas)];
        }

        return ['evento' => $coincidencias[0], 'error' => null];
    }

    /**
     * Productos marcados como faltantes de un supermercado (por nombre) que
     * todavía no están marcados como comprados, formateados como texto listo
     * para enviar por Telegram.
     */
    private function textoListaCompra(string $nombreSupermercado): string
    {
        $productos = $this->faltantesPorSupermercado($nombreSupermercado);

        if (empty($productos)) {
            return "No falta nada de {$nombreSupermercado} 🛒";
        }

        $lineas = array_map(static fn (array $p) => '- ' . $p['nombre'], $productos);

        return "Lista de la compra ({$nombreSupermercado}):\n" . implode("\n", $lineas);
    }

    /**
     * @return array<int, array{producto_id: int, nombre: string}>
     */
    private function faltantesPorSupermercado(string $nombreSupermercado): array
    {
        $faltanteModel = new CompraFaltanteModel();

        $faltantes = $faltanteModel
            ->select('compra_faltantes.producto_id, compra_productos.nombre')
            ->join('compra_productos', 'compra_productos.id = compra_faltantes.producto_id')
            ->join('compra_supermercados', 'compra_supermercados.id = compra_productos.supermercado_id')
            ->where('compra_supermercados.nombre', $nombreSupermercado)
            ->orderBy('compra_productos.nombre', 'ASC')
            ->findAll();

        if (empty($faltantes)) {
            return [];
        }

        $ids = array_column($faltantes, 'producto_id');

        $compradoModel = new CompraCompradoModel();
        $idsComprados  = array_column(
            $compradoModel->select('producto_id')->whereIn('producto_id', $ids)->findAll(),
            'producto_id'
        );

        return array_values(array_filter(
            $faltantes,
            static fn (array $p) => !in_array($p['producto_id'], $idsComprados, true)
        ));
    }

    /**
     * Envía la respuesta por Telegram. Delega en TelegramService (compartido
     * con el comando spark de recordatorios) para no duplicar la llamada a
     * sendMessage; cualquier fallo queda solo logueado ahí, nunca debe romper
     * la respuesta 200 que se le da a Telegram.
     */
    private function enviarMensajeTelegram(int $chatId, string $texto, bool $markdown = true): void
    {
        (new \App\Services\TelegramService())->enviarMensaje($chatId, $texto, $markdown);
    }

    /**
     * Whitelist de chat_id permitidos, en braintogram.chatIdsAutorizados
     * (lista separada por comas). Sin configurar -> no se filtra nada (null,
     * igual que secret_valido cuando no hay secret) porque el bot todavía no
     * existe y conviene poder probar sin haber decidido aún el chat_id real.
     */
    private function chatAutorizado(?int $chatId): ?bool
    {
        $lista = env('braintogram.chatIdsAutorizados');
        if ($lista === null || trim((string) $lista) === '') {
            return null;
        }

        if ($chatId === null) {
            return false;
        }

        $autorizados = array_map('trim', explode(',', (string) $lista));
        return in_array((string) $chatId, $autorizados, true);
    }

    /**
     * Rate limit simple por chat_id vía cache de archivos: contador con TTL
     * de RATE_LIMIT_WINDOW segundos, se corta al superar RATE_LIMIT_MAX.
     */
    private function dentroDeLimite(int $chatId, bool $imagen = false): bool
    {
        $cache = \Config\Services::cache();
        $key   = 'braintogram_rate_' . ($imagen ? 'img_' : '') . $chatId;

        $actual = (int) ($cache->get($key) ?? 0);
        $cache->save($key, $actual + 1, self::RATE_LIMIT_WINDOW);

        return $actual < ($imagen ? self::RATE_LIMIT_MAX_IMAGENES : self::RATE_LIMIT_MAX);
    }

    /**
     * Extrae los campos relevantes de un update de Telegram, sea cual sea su
     * tipo. Devuelve todo a null si el JSON no es válido o no reconocemos la
     * forma del update, pero el raw_json siempre queda guardado.
     */
    private function parseUpdate(?array $data): array
    {
        $vacio = [
            'update_id'      => null,
            'tipo'           => 'invalido',
            'chat_id'        => null,
            'chat_type'      => null,
            'from_id'        => null,
            'from_username'  => null,
            'from_nombre'    => null,
            'texto'          => null,
            'fecha_telegram' => null,
        ];

        if ($data === null) {
            return $vacio;
        }

        $vacio['update_id'] = isset($data['update_id']) ? (int) $data['update_id'] : null;

        $mensaje = null;
        $tipo    = 'otro';
        foreach (['message', 'edited_message', 'channel_post', 'edited_channel_post'] as $clave) {
            if (isset($data[$clave]) && is_array($data[$clave])) {
                $mensaje = $data[$clave];
                $tipo    = $clave;
                break;
            }
        }

        if ($mensaje !== null) {
            $from = $mensaje['from'] ?? [];
            $chat = $mensaje['chat'] ?? [];

            $vacio['tipo']           = $tipo;
            $vacio['chat_id']        = isset($chat['id']) ? (int) $chat['id'] : null;
            $vacio['chat_type']      = $chat['type'] ?? null;
            $vacio['from_id']        = isset($from['id']) ? (int) $from['id'] : null;
            $vacio['from_username']  = $from['username'] ?? null;
            $vacio['from_nombre']    = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')) ?: null;
            $vacio['texto']          = $mensaje['text'] ?? $mensaje['caption'] ?? null;
            $vacio['fecha_telegram'] = isset($mensaje['date']) ? date('Y-m-d H:i:s', (int) $mensaje['date']) : null;

            return $vacio;
        }

        if (isset($data['callback_query']) && is_array($data['callback_query'])) {
            $cq   = $data['callback_query'];
            $from = $cq['from'] ?? [];
            $chat = $cq['message']['chat'] ?? [];

            $vacio['tipo']           = 'callback_query';
            $vacio['chat_id']        = isset($chat['id']) ? (int) $chat['id'] : null;
            $vacio['chat_type']      = $chat['type'] ?? null;
            $vacio['from_id']        = isset($from['id']) ? (int) $from['id'] : null;
            $vacio['from_username']  = $from['username'] ?? null;
            $vacio['from_nombre']    = trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? '')) ?: null;
            $vacio['texto']          = $cq['data'] ?? null;
            $vacio['fecha_telegram'] = isset($cq['message']['date']) ? date('Y-m-d H:i:s', (int) $cq['message']['date']) : null;

            return $vacio;
        }

        $vacio['tipo'] = 'otro';
        return $vacio;
    }

    /**
     * Log de ingesta: pantalla protegida (auth) para verificar visualmente
     * que los mensajes llegan y con qué datos exactos.
     */
    public function index()
    {
        $mensajes = $this->model->orderBy('id', 'DESC')->paginate(30);

        return view($this->vista('braintogram/index'), [
            'mensajes'    => $mensajes,
            'pager'       => $this->model->pager,
            'webhookUrl'  => site_url('braintogram/webhook'),
        ]);
    }

    public function ver(int $id)
    {
        $mensaje = $this->model->find($id);
        if (!$mensaje) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Mensaje no encontrado');
        }

        return view($this->vista('braintogram/ver'), ['mensaje' => $mensaje]);
    }

    private function vista(string $vista): string
    {
        $nueva = $this->request->getGet('nueva');
        if ($nueva !== null) {
            session()->set('braintogram_nueva', $nueva === '1');
        }
        return session('braintogram_nueva') !== false ? $vista . '_nueva' : $vista;
    }
}
