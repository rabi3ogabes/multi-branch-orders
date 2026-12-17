<?php

namespace App\Domain\Notifications\Push;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Firebase Cloud Messaging, HTTP v1 API.
 *
 * Authenticates with a service account: a JWT signed with its private key
 * (RS256, openssl) is exchanged for an OAuth access token, cached until
 * shortly before it expires. HTTP v1 sends one message per token.
 */
final class FcmPushSender implements PushSender
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private readonly Cache $cache,
        private readonly string $projectId,
        private readonly string $credentialsPath,
    ) {}

    public function send(PushMessage $message, array $tokens): array
    {
        if ($tokens === []) {
            return [];
        }

        $accessToken = $this->accessToken();
        $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
        $gone = [];

        foreach ($tokens as $token) {
            $response = Http::withToken($accessToken)->acceptJson()->timeout(10)
                ->post($url, ['message' => $this->payload($message, $token)]);

            if ($response->successful()) {
                continue;
            }

            if ($this->isUnregistered($response)) {
                $gone[] = $token;

                continue;
            }

            Log::warning('FCM send failed', ['status' => $response->status(), 'error' => $response->json('error.status')]);
        }

        return $gone;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PushMessage $message, string $token): array
    {
        $priority = $message->highPriority;

        return [
            'token' => $token,
            'data' => (object) $message->data,
            'android' => ['priority' => $priority ? 'HIGH' : 'NORMAL'],
            'apns' => [
                'headers' => ['apns-priority' => $priority ? '10' : '5', 'apns-push-type' => 'background'],
                'payload' => ['aps' => ['content-available' => 1]],
            ],
        ];
    }

    /** The token is gone: HTTP 404 (NOT_FOUND) or an UNREGISTERED error code. */
    private function isUnregistered(Response $response): bool
    {
        if ($response->status() === 404) {
            return true;
        }

        $details = $response->json('error.details');
        foreach (is_array($details) ? $details : [] as $detail) {
            if (is_array($detail) && ($detail['errorCode'] ?? null) === 'UNREGISTERED') {
                return true;
            }
        }

        return false;
    }

    private function accessToken(): string
    {
        $key = 'fcm:access-token:'.$this->projectId;
        $cached = $this->cache->get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $credentials = $this->credentials();
        $tokenUri = $credentials['token_uri'] ?? self::DEFAULT_TOKEN_URI;
        $now = time();

        $jwt = $this->jwt([
            'iss' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], $credentials['private_key']);

        $response = Http::asForm()->timeout(10)->post($tokenUri, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('FCM: could not obtain an access token (HTTP '.$response->status().').');
        }

        $ttl = max(60, (int) $response->json('expires_in', 3600) - 120);
        $this->cache->put($key, $token, $ttl);

        return $token;
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri?: string}
     */
    private function credentials(): array
    {
        $json = is_file($this->credentialsPath) ? file_get_contents($this->credentialsPath) : false;
        $data = $json === false ? null : json_decode($json, true);

        if (! is_array($data) || ! is_string($data['client_email'] ?? null) || ! is_string($data['private_key'] ?? null)) {
            throw new RuntimeException('FCM: FCM_CREDENTIALS must point to a service-account JSON file.');
        }

        $credentials = ['client_email' => $data['client_email'], 'private_key' => $data['private_key']];
        if (is_string($data['token_uri'] ?? null)) {
            $credentials['token_uri'] = $data['token_uri'];
        }

        return $credentials;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function jwt(array $claims, string $privateKey): string
    {
        $segments = [
            self::base64url((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
            self::base64url((string) json_encode($claims)),
        ];
        $input = implode('.', $segments);

        $key = openssl_pkey_get_private($privateKey);
        if ($key === false || ! openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('FCM: could not sign the token request with the service-account key.');
        }

        return $input.'.'.self::base64url($signature);
    }

    private static function base64url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
