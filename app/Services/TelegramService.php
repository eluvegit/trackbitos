<?php

namespace App\Services;

/**
 * Envío saliente a la API de Telegram (sendMessage). Separado de Braintogram
 * (que solo atiende el webhook entrante) para poder reutilizarlo también
 * desde comandos spark que no tienen contexto de Controller/Request.
 */
class TelegramService
{
    private const MAX_PIE = 1024;

    /** Botón «Menú» de Telegram. Los atiende Braintogram::atenderComando(); tras cambiarlos, `php spark braintogram:menu`. */
    public const COMANDOS = [
        'hoy'           => 'Calendario y tareas de hoy',
        'tareas'        => 'Mis tareas por niveles',
        'compra'        => 'Lista de la compra',
        'notas'         => 'Mis últimas notas',
        'imprimir'      => 'Qué piezas imprimir',
        'huecos'        => 'Huecos libres',
        'recordatorios' => 'Recordatorios',
        'ayuda'         => 'Todo lo que puedes pedirme',
    ];

    /** Pone COMANDOS en el botón «Menú» de ese chat. Devuelve null si ha ido bien, o el error. */
    public function registrarMenu(int $chatId): ?string
    {
        $token = env('braintogram.botToken');
        if (!$token) {
            return 'braintogram.botToken no está configurado en el .env.';
        }

        $comandos = [];
        foreach (self::COMANDOS as $comando => $descripcion) {
            $comandos[] = ['command' => $comando, 'description' => $descripcion];
        }

        try {
            \Config\Services::curlrequest()->post("https://api.telegram.org/bot{$token}/setMyCommands", [
                'json'    => ['commands' => $comandos, 'scope' => ['type' => 'chat', 'chat_id' => $chatId]],
                'timeout' => 10,
            ]);

            return null;
        } catch (\Throwable $e) {
            return str_replace($token, '***', $e->getMessage());
        }
    }

    /**
     * Envía un mensaje de texto al chat indicado. Sin braintogram.botToken
     * configurado no hace nada (permite seguir probando sin bot real).
     * Cualquier fallo de red/API queda solo logueado, nunca lanza excepción.
     * $markdown = false para texto con URLs o títulos ajenos (un «_» suelto
     * rompe el Markdown y Telegram rechaza el mensaje entero).
     * $botones: filas de [texto, dato]; al pulsarlos llega un callback_query.
     */
    public function enviarMensaje(int $chatId, string $texto, bool $markdown = true, array $botones = []): bool
    {
        $token = env('braintogram.botToken');
        if (!$token) {
            return false;
        }

        try {
            $client = \Config\Services::curlrequest();
            $client->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'json' => [
                    'chat_id'    => $chatId,
                    'text'       => $texto,
                    'link_preview_options' => ['is_disabled' => true],
                ] + ($markdown ? ['parse_mode' => 'Markdown'] : []) + ($botones ? ['reply_markup' => self::teclado($botones)] : []),
                'timeout' => 5,
            ]);

            return true;
        } catch (\Throwable $e) {
            log_message('error', 'TelegramService: fallo al enviar mensaje: {msg}', ['msg' => str_replace($token, '***', $e->getMessage())]);

            // 400 = no le gusta el Markdown: mejor sin formato que callado
            return $markdown && str_contains($e->getMessage(), 'error: 400')
                && $this->enviarMensaje($chatId, str_replace('*', '', $texto), false, $botones);
        }
    }

    private static function teclado(array $filas): array
    {
        return ['inline_keyboard' => array_map(
            static fn (array $fila) => array_map(static fn (array $b) => ['text' => $b[0], 'callback_data' => $b[1]], $fila),
            array_values(array_filter($filas))
        )];
    }

    /** Contesta a un botón pulsado: apaga su reloj y cambia el mensaje donde estaba. */
    public function responderBoton(string $callbackId, int $chatId, int $mensajeId, string $texto, array $botones): void
    {
        $token = env('braintogram.botToken');
        if (!$token) {
            return;
        }
        $llamadas = [
            'answerCallbackQuery' => ['callback_query_id' => $callbackId],
            'editMessageText'     => ['chat_id' => $chatId, 'message_id' => $mensajeId, 'text' => $texto,
                'link_preview_options' => ['is_disabled' => true], 'reply_markup' => self::teclado($botones)],
        ];
        foreach ($llamadas as $metodo => $datos) {
            try {
                \Config\Services::curlrequest([], null, null, false)->post("https://api.telegram.org/bot{$token}/{$metodo}", ['json' => $datos, 'timeout' => 5]);
            } catch (\Throwable $e) {
                // Un 400 al editar suele ser «no ha cambiado nada» (botón pulsado dos veces)
                log_message('warning', 'TelegramService: {m}: {msg}', ['m' => $metodo, 'msg' => str_replace($token, '***', $e->getMessage())]);
            }
        }
    }

    /**
     * Los botones de los mensajes solo llegan si el webhook los admite. Si se registró
     * con una lista que no los lleva, lo vuelve a registrar igual añadiéndolos.
     * Devuelve qué ha pasado, para enseñarlo por consola.
     */
    public function asegurarBotones(): string
    {
        $token = env('braintogram.botToken');
        if (!$token) {
            return 'braintogram.botToken no está configurado en el .env.';
        }
        try {
            $cliente   = \Config\Services::curlrequest([], null, null, false);
            $info      = json_decode((string) $cliente->get("https://api.telegram.org/bot{$token}/getWebhookInfo", ['timeout' => 10])->getBody(), true)['result'] ?? [];
            $admitidos = $info['allowed_updates'] ?? [];
            if (empty($info['url'])) {
                return 'El bot no tiene webhook registrado: los botones no funcionarán.';
            }
            if (!$admitidos || in_array('callback_query', $admitidos, true)) {
                return 'Los botones de los mensajes ya funcionan.';
            }
            $secreto = env('braintogram.webhookSecret');
            $cliente->post("https://api.telegram.org/bot{$token}/setWebhook", ['json' => [
                'url'             => $info['url'],
                'allowed_updates' => [...$admitidos, 'callback_query'],
            ] + ($secreto ? ['secret_token' => (string) $secreto] : []) + (isset($info['max_connections']) ? ['max_connections' => $info['max_connections']] : []), 'timeout' => 10]);

            return 'Activados los botones de los mensajes en el webhook.';
        } catch (\Throwable $e) {
            return 'No se ha podido comprobar el webhook: ' . str_replace($token, '***', $e->getMessage());
        }
    }

    /** Foto con pie en Markdown. False si no ha salido: quien llama manda el texto suelto. */
    public function enviarFoto(int $chatId, string $jpg, string $pie): bool
    {
        $token = env('braintogram.botToken');
        if (!$token || mb_strlen($pie) > self::MAX_PIE) {
            return false;
        }

        try {
            \Config\Services::curlrequest([], null, null, false)->post("https://api.telegram.org/bot{$token}/sendPhoto", [
                'multipart' => [
                    'chat_id'    => (string) $chatId,
                    'caption'    => $pie,
                    'parse_mode' => 'Markdown',
                    'photo'      => new \CURLStringFile($jpg, 'pieza.jpg', 'image/jpeg'),
                ],
                'timeout' => 20,
            ]);

            return true;
        } catch (\Throwable $e) {
            log_message('error', 'TelegramService: fallo al enviar foto: {msg}', ['msg' => str_replace($token, '***', $e->getMessage())]);

            return false;
        }
    }

    /**
     * Bytes de un fichero que alguien ha mandado al bot (getFile + descarga).
     * Telegram no deja a los bots bajar más de 20 MB.
     *
     * @throws \RuntimeException con un mensaje para la persona (sin el token)
     */
    public function descargarFichero(string $fileId, int $max): string
    {
        $token = env('braintogram.botToken');
        if (!$token) {
            throw new \RuntimeException('Falta el token del bot en el .env.');
        }

        try {
            $client = \Config\Services::curlrequest();
            $r      = $client->post("https://api.telegram.org/bot{$token}/getFile", ['json' => ['file_id' => $fileId], 'timeout' => 10]);
            $f      = json_decode((string) $r->getBody(), true)['result'] ?? [];
            if (empty($f['file_path']) || (int) ($f['file_size'] ?? 0) > $max) {
                throw new \RuntimeException('getFile sin ruta o demasiado grande');
            }

            return (string) $client->get("https://api.telegram.org/file/bot{$token}/{$f['file_path']}", ['timeout' => 60])->getBody();
        } catch (\Throwable $e) {
            log_message('error', 'TelegramService: fallo al descargar: {msg}', ['msg' => str_replace($token, '***', $e->getMessage())]);

            throw new \RuntimeException('Telegram no me la ha dejado descargar.');
        }
    }

    /**
     * chat_id de la whitelist braintogram.chatIdsAutorizados (lista separada
     * por comas), como destinatarios por defecto de avisos automáticos como
     * el resumen diario de recordatorios.
     *
     * @return list<int>
     */
    public function chatIdsAutorizados(): array
    {
        $lista = env('braintogram.chatIdsAutorizados');
        if ($lista === null || trim((string) $lista) === '') {
            return [];
        }

        return array_values(array_map(
            'intval',
            array_filter(array_map('trim', explode(',', (string) $lista)))
        ));
    }
}
