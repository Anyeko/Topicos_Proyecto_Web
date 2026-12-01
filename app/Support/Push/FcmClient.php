<?php

namespace App\Support\Push;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envía notificaciones push con Firebase Cloud Messaging (API HTTP v1). No usa ninguna librería de Google: firma con la clave privada
 * de la cuenta de servicio un JWT (RS256), lo cambia por un token de acceso (dura una hora y se guarda en el caché) y con él llama a
 * `messages:send`.
 *
 * Mientras no haya credenciales configuradas ({@see self::configured()}) no envía nada y no falla: el sistema sigue funcionando y las
 * notificaciones simplemente quedan apagadas. Nunca lanza excepciones (una notificación que no sale no debe tumbar el recorrido).
 */
class FcmClient
{
    /** Resultados de un envío. */
    public const SENT = 'sent';
    public const DISABLED = 'disabled';
    public const FAILED = 'failed';
    /** Firebase dice que ese teléfono ya no existe (desinstaló la app o el identificador venció): hay que olvidar el token. */
    public const INVALID_TOKEN = 'invalid_token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const TOKEN_URI = 'https://oauth2.googleapis.com/token';
    private const ACCESS_TOKEN_KEY = 'fcm:access-token';

    /** @var array<string, mixed>|null|false false = todavía no se leyó */
    private array|null|false $credentials = false;

    /** ¿Hay una cuenta de servicio válida configurada? */
    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    /** Envía a todos los teléfonos suscritos al tema (las notificaciones de una zona). */
    public function toTopic(string $topic, array $data, int $ttlSeconds = 1800): string
    {
        return $this->send(['topic' => $topic] + $this->payload($data, $ttlSeconds), false);
    }

    /** Envía a un solo teléfono. */
    public function toToken(string $token, array $data, int $ttlSeconds = 300): string
    {
        return $this->send(['token' => $token] + $this->payload($data, $ttlSeconds), true);
    }

    /**
     * Solo datos (sin «notification»): así la app recibe siempre el mensaje en `onMessageReceived`, esté abierta o no, y es ella quien
     * arma la notificación (canal, ícono y a dónde lleva al tocarla). Los valores de «data» deben ser texto. Prioridad alta para que
     * llegue con el teléfono en reposo, y vencimiento corto: un «el camión se acerca» de hace una hora ya no sirve.
     *
     * @return array{data: array<string, string>, android: array{priority: string, ttl: string}}
     */
    private function payload(array $data, int $ttlSeconds): array
    {
        return [
            'data' => array_map(fn ($value) => (string) $value, $data),
            'android' => ['priority' => 'HIGH', 'ttl' => max(0, $ttlSeconds) . 's'],
        ];
    }

    private function send(array $message, bool $toDevice): string
    {
        $credentials = $this->credentials();

        if ($credentials === null) {
            return self::DISABLED;
        }

        $project = config('services.fcm.project_id') ?: ($credentials['project_id'] ?? null);

        if (! is_string($project) || $project === '') {
            Log::warning('FCM: falta el id del proyecto de Firebase (FCM_PROJECT_ID o «project_id» en el JSON).');

            return self::FAILED;
        }

        try {
            // Si el token de acceso guardado venció antes de lo esperado (401), se pide uno nuevo y se reintenta una vez.
            foreach ([false, true] as $renew) {
                $access = $this->accessToken($credentials, $renew);

                if ($access === null) {
                    return self::FAILED;
                }

                $response = Http::withToken($access)->acceptJson()->timeout($this->timeout())
                    ->post("https://fcm.googleapis.com/v1/projects/{$project}/messages:send", ['message' => $message]);

                if ($response->status() !== 401) {
                    break;
                }
            }
        } catch (Throwable $e) {
            Log::warning('FCM: no se pudo enviar la notificación: ' . $e->getMessage());

            return self::FAILED;
        }

        if ($response->successful()) {
            return self::SENT;
        }

        if ($toDevice && $this->isDeadToken($response->status(), $response->json('error.status'), $response->json('error.details'))) {
            return self::INVALID_TOKEN;
        }

        Log::warning('FCM: Firebase rechazó la notificación (' . $response->status() . '): ' . $response->body());

        return self::FAILED;
    }

    /** El mensaje fue a un token que Firebase ya no reconoce. */
    private function isDeadToken(int $status, mixed $errorStatus, mixed $details): bool
    {
        if ($status === 404 || $errorStatus === 'NOT_FOUND') {
            return true;
        }

        foreach (is_array($details) ? $details : [] as $detail) {
            if (($detail['errorCode'] ?? null) === 'UNREGISTERED') {
                return true;
            }
        }

        // «INVALID_ARGUMENT» en un envío a un token es que el texto del token no es válido.
        return $status === 400 && $errorStatus === 'INVALID_ARGUMENT';
    }

    /** @param  array<string, mixed>  $credentials */
    private function accessToken(array $credentials, bool $renew): ?string
    {
        if ($renew) {
            Cache::forget(self::ACCESS_TOKEN_KEY);
        }

        $cached = Cache::get(self::ACCESS_TOKEN_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $uri = (string) ($credentials['token_uri'] ?? self::TOKEN_URI);
        $assertion = $this->assertion($credentials, $uri);

        if ($assertion === null) {
            Log::warning('FCM: la clave privada de la cuenta de servicio no es válida.');

            return null;
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout($this->timeout())->post($uri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
        } catch (Throwable $e) {
            Log::warning('FCM: no se pudo pedir el token de acceso: ' . $e->getMessage());

            return null;
        }

        $token = $response->json('access_token');

        if (! $response->successful() || ! is_string($token) || $token === '') {
            Log::warning('FCM: Google no entregó el token de acceso (' . $response->status() . '): ' . $response->body());

            return null;
        }

        // Se guarda un poco menos de lo que dura, para no usar uno a punto de vencer.
        Cache::put(self::ACCESS_TOKEN_KEY, $token, now()->addSeconds(max(60, (int) $response->json('expires_in', 3600) - 300)));

        return $token;
    }

    /** El JWT firmado (RS256) que Google cambia por un token de acceso. */
    private function assertion(array $credentials, string $audience): ?string
    {
        $key = openssl_pkey_get_private((string) $credentials['private_key']);

        if ($key === false) {
            return null;
        }

        $now = time();
        $input = $this->base64Url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']))
            . '.' . $this->base64Url((string) json_encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $audience,
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

        if (! openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return $input . '.' . $this->base64Url($signature);
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.fcm.timeout', 5));
    }

    /** El JSON de la cuenta de servicio, o null si no está configurado, no existe o no tiene lo necesario. */
    private function credentials(): ?array
    {
        if ($this->credentials !== false) {
            return $this->credentials;
        }

        $this->credentials = null;
        $path = config('services.fcm.credentials');

        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = trim($path);
        $full = preg_match('#^([A-Za-z]:[\\\\/]|[\\\\/])#', $path) === 1 ? $path : base_path($path);

        if (! is_file($full)) {
            Log::warning("FCM: no existe el archivo de credenciales de Firebase ({$full}).");

            return null;
        }

        $json = json_decode((string) file_get_contents($full), true);

        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            Log::warning('FCM: el archivo de credenciales de Firebase no es una cuenta de servicio válida.');

            return null;
        }

        return $this->credentials = $json;
    }
}
