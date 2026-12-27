<?php

namespace App\Services;

use App\Models\PushSuscripcionModel;
use Firebase\JWT\JWT;

/**
 * Notificaciones a la app instalada desde Chrome (Web Push), sin librería aparte:
 * cifrado aes128gcm (RFC 8291) y firma VAPID (RFC 8292). El par de claves del servidor
 * se crea solo la primera vez en writable/push/vapid.json; si se pierde, cada móvil
 * vuelve a suscribirse al abrir Tareas.
 */
class WebPushService
{
    private const FICHERO = WRITEPATH . 'push/vapid.json';
    private const TTL     = 86400;

    private PushSuscripcionModel $suscripciones;

    public function __construct()
    {
        $this->suscripciones = new PushSuscripcionModel();
    }

    public function clavePublica(): string
    {
        return $this->vapid()['publica'];
    }

    public function guardar(string $endpoint, string $p256dh, string $auth, string $dispositivo): bool
    {
        if (! preg_match('~^https://[^\s]+$~', $endpoint) || strlen(self::deB64($p256dh)) !== 65 || strlen(self::deB64($auth)) !== 16) {
            return false;
        }
        $hash  = hash('sha256', $endpoint);
        $fila  = ['endpoint' => $endpoint, 'endpoint_hash' => $hash, 'p256dh' => $p256dh, 'auth' => $auth, 'dispositivo' => mb_substr($dispositivo, 0, 60)];
        $vieja = $this->suscripciones->where('endpoint_hash', $hash)->first();

        return (bool) ($vieja ? $this->suscripciones->update($vieja['id'], $fila) : $this->suscripciones->insert($fila));
    }

    public function quitar(string $endpoint): void
    {
        $this->suscripciones->where('endpoint_hash', hash('sha256', $endpoint))->delete();
    }

    /** Manda el aviso a todos los dispositivos. Devuelve a cuántos ha llegado; nunca lanza. */
    public function enviar(array $aviso): int
    {
        $enviados = 0;
        foreach ($this->suscripciones->findAll() as $s) {
            try {
                $codigo = $this->enviarA($s, json_encode($aviso, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            } catch (\Throwable $e) {
                log_message('error', 'WebPush: {e}', ['e' => $e->getMessage()]);
                continue;
            }
            if ($codigo >= 200 && $codigo < 300) {
                $enviados++;
            } elseif ($codigo === 404 || $codigo === 410) {
                $this->suscripciones->delete($s['id']); // la app se desinstaló o se quitó el permiso
            } else {
                log_message('error', 'WebPush: el servicio de {d} respondió {c}', ['d' => $s['dispositivo'], 'c' => $codigo]);
            }
        }

        return $enviados;
    }

    private function enviarA(array $s, string $texto): int
    {
        $vapid = $this->vapid();
        $url   = parse_url($s['endpoint']);
        $jwt   = JWT::encode([
            'aud' => $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : ''),
            'exp' => time() + 12 * 3600,
            'sub' => rtrim(base_url(), '/'),
        ], $vapid['privada'], 'ES256');

        // http_errors=false: aquí el código decide si se borra la suscripción
        return \Config\Services::curlrequest([], null, null, false)->post($s['endpoint'], [
            'headers' => [
                'Authorization'    => 'vapid t=' . $jwt . ', k=' . $vapid['publica'],
                'Content-Type'     => 'application/octet-stream',
                'Content-Encoding' => 'aes128gcm',
                'TTL'              => (string) self::TTL,
                'Urgency'          => 'high',
            ],
            'body'        => self::cifrar($texto, self::deB64($s['p256dh']), self::deB64($s['auth'])),
            'timeout'     => 10,
            'http_errors' => false,
        ])->getStatusCode();
    }

    /** RFC 8291: un solo registro aes128gcm con la clave pública efímera en la cabecera. */
    public static function cifrar(string $texto, string $publicaMovil, string $auth): string
    {
        [$efimera, $publica] = self::par();
        $compartida = openssl_pkey_derive(self::pem($publicaMovil), $efimera, 32);
        if ($compartida === false) {
            throw new \RuntimeException('No se ha podido derivar la clave: ' . openssl_error_string());
        }
        $compartida = str_pad($compartida, 32, "\0", STR_PAD_LEFT);
        $ikm   = hash_hkdf('sha256', $compartida, 32, "WebPush: info\0" . $publicaMovil . $publica, $auth);
        $sal   = random_bytes(16);
        $clave = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sal);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sal);
        $tag   = '';
        $cifra = openssl_encrypt($texto . "\x02", 'aes-128-gcm', $clave, OPENSSL_RAW_DATA, $nonce, $tag);

        return $sal . pack('N', 4096) . chr(65) . $publica . $cifra . $tag;
    }

    /** @return array{publica: string, privada: string} */
    private function vapid(): array
    {
        $datos = is_file(self::FICHERO) ? json_decode((string) file_get_contents(self::FICHERO), true) : null;
        if (! empty($datos['publica']) && ! empty($datos['privada'])) {
            return $datos;
        }
        [$clave, $publica] = self::par();
        if (! openssl_pkey_export($clave, $pem)) {
            throw new \RuntimeException('No se ha podido guardar la clave: ' . openssl_error_string());
        }
        $datos = ['publica' => self::b64($publica), 'privada' => $pem];
        if (! is_dir(dirname(self::FICHERO))) {
            mkdir(dirname(self::FICHERO), 0700, true);
        }
        if (file_put_contents(self::FICHERO, json_encode($datos), LOCK_EX) === false) {
            throw new \RuntimeException('No se puede escribir en writable/push.');
        }
        @chmod(self::FICHERO, 0600);

        return $datos;
    }

    /** @return array{0: \OpenSSLAsymmetricKey, 1: string} clave P-256 y su pública sin comprimir (65 bytes) */
    private static function par(): array
    {
        $clave = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($clave === false) {
            throw new \RuntimeException('openssl no crea claves: ' . openssl_error_string());
        }
        $ec = openssl_pkey_get_details($clave)['ec'];

        return [$clave, "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)];
    }

    private static function pem(string $publica): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $publica;

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function b64(string $b): string
    {
        return rtrim(strtr(base64_encode($b), '+/', '-_'), '=');
    }

    private static function deB64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'));
    }
}
