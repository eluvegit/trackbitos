<?php

namespace App\Services;

class TranscripcionService
{
    private const API_URL   = 'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/@cf/openai/whisper-large-v3-turbo';
    public const  MAX_BYTES = 10 * 1024 * 1024;

    public static function disponible(): bool
    {
        return (bool) env('cloudflare.accountId') && (bool) env('cloudflare.aiToken');
    }

    /** @throws \RuntimeException con un mensaje para la persona */
    public function transcribir(string $audio): string
    {
        if (! self::disponible()) {
            throw new \RuntimeException('Faltan cloudflare.accountId y cloudflare.aiToken en el .env.');
        }
        if ($audio === '' || strlen($audio) > self::MAX_BYTES) {
            throw new \RuntimeException('El audio está vacío o es demasiado grande.');
        }

        try {
            $r = \Config\Services::curlrequest()->post(sprintf(self::API_URL, env('cloudflare.accountId')), [
                'headers'     => ['Authorization' => 'Bearer ' . env('cloudflare.aiToken')],
                'json'        => ['audio' => base64_encode($audio), 'task' => 'transcribe', 'language' => 'es', 'vad_filter' => true],
                'timeout'     => 60,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'TranscripcionService: {msg}', ['msg' => $e->getMessage()]);

            throw new \RuntimeException('No he podido conectar con Cloudflare.');
        }

        $data = json_decode((string) $r->getBody(), true);
        if ($r->getStatusCode() !== 200 || ! is_string($data['result']['text'] ?? null)) {
            $detalle = $data['errors'][0]['message'] ?? 'respuesta inesperada';
            log_message('error', 'TranscripcionService: HTTP {http}: {msg}', ['http' => $r->getStatusCode(), 'msg' => $detalle]);

            throw new \RuntimeException("Cloudflare no ha podido transcribirlo (HTTP {$r->getStatusCode()}: {$detalle}).");
        }

        return trim($data['result']['text']);
    }
}
