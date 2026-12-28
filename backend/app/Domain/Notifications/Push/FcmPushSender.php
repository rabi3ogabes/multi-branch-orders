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
 *
 * Data-only messages keep their background delivery (content-available on
 * iOS). A message with a notification block also carries the platform
 * blocks: Android tag and sound, an APNs alert, and a Web Push notification
 * whose tap opens `fcm_options.link` (absolute, on APP_URL).
 *
 * Topics go through the Instance ID batch API (batchAdd / batchRemove, up to
 * 1000 tokens a call) with the same OAuth token; HTTP v1 has no topic
 * management endpoint of its own.
 */
final class FcmPushSender implements PushSender, PushTopics
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    private const IID_URL = 'https://iid.googleapis.com/iid/v1';

    private const TOPIC_BATCH = 1000;

    public function __construct(
        private readonly Cache $cache,
        private readonly string $projectId,
        /** A path to the service-account JSON file, or the JSON itself (as saved in the admin). */
        private readonly string $credentials,
    ) {}

    /**
     * Exchanges the service account for a fresh access token, without the
     * cache: the admin's connection check. Throws when Google refuses.
     */
    public function verify(): void
    {
        $this->fetchAccessToken();
    }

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

    public function subscribe(string $topic, array $tokens): array
    {
        return $this->topicBatch('batchAdd', $topic, $tokens);
    }

    public function unsubscribe(string $topic, array $tokens): array
    {
        return $this->topicBatch('batchRemove', $topic, $tokens);
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string> tokens the Instance ID service no longer knows
     */
    private function topicBatch(string $operation, string $topic, array $tokens): array
    {
        if ($tokens === []) {
            return [];
        }

        $accessToken = $this->accessToken();
        $gone = [];

        foreach (array_chunk($tokens, self::TOPIC_BATCH) as $chunk) {
            $response = Http::withToken($accessToken)
                ->withHeaders(['access_token_auth' => 'true'])
                ->acceptJson()->timeout(10)
                ->post(self::IID_URL.':'.$operation, ['to' => '/topics/'.$topic, 'registration_tokens' => $chunk]);

            if (! $response->successful()) {
                Log::warning('FCM topic change failed', ['operation' => $operation, 'topic' => $topic, 'status' => $response->status()]);

                continue;
            }

            $results = $response->json('results');
            foreach (is_array($results) ? array_values($results) : [] as $i => $result) {
                $error = is_array($result) ? ($result['error'] ?? null) : null;
                if (in_array($error, ['NOT_FOUND', 'INVALID_ARGUMENT'], true) && isset($chunk[$i])) {
                    $gone[] = $chunk[$i];
                }
            }
        }

        return $gone;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PushMessage $message, string $token): array
    {
        $priority = $message->highPriority;
        $notification = $message->notification;

        if ($notification === null) {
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

        $android = ['sound' => 'default'];
        if ($message->channel !== null) {
            $android['channel_id'] = $message->channel;
        }
        $apnsHeaders = ['apns-priority' => $priority ? '10' : '5', 'apns-push-type' => 'alert'];
        $web = ['title' => $notification->title, 'body' => $notification->body, 'icon' => '/icons/Icon-192.png'];

        if ($message->collapseKey !== null) {
            $android['tag'] = $message->collapseKey;
            $apnsHeaders['apns-collapse-id'] = $message->collapseKey;
            $web['tag'] = $message->collapseKey;
        }

        $webpush = [
            'headers' => ['Urgency' => $priority ? 'high' : 'normal'],
            'notification' => $web,
        ];
        $link = $this->absoluteLink($message->link);
        if ($link !== null) {
            $webpush['fcm_options'] = ['link' => $link];
        }

        $payload = [
            'token' => $token,
            'notification' => ['title' => $notification->title, 'body' => $notification->body],
            'data' => (object) $message->data,
            'android' => [
                'priority' => $priority ? 'HIGH' : 'NORMAL',
                'notification' => $android,
            ],
            'apns' => [
                'headers' => $apnsHeaders,
                'payload' => ['aps' => [
                    'alert' => ['title' => $notification->title, 'body' => $notification->body],
                    'sound' => 'default',
                ]],
            ],
            'webpush' => $webpush,
        ];

        if ($message->collapseKey !== null) {
            $payload['android']['collapse_key'] = $message->collapseKey;
        }

        return $payload;
    }

    /** Web Push needs an absolute link; app paths are resolved against APP_URL. */
    private function absoluteLink(?string $link): ?string
    {
        if ($link === null || $link === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $link) === 1) {
            return $link;
        }

        return rtrim((string) config('app.url'), '/').'/'.ltrim($link, '/');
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

        [$token, $ttl] = $this->fetchAccessToken();
        $this->cache->put($key, $token, $ttl);

        return $token;
    }

    /**
     * @return array{0: string, 1: int} the token and how long to keep it, in seconds
     */
    private function fetchAccessToken(): array
    {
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

        return [$token, max(60, (int) $response->json('expires_in', 3600) - 120)];
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri?: string}
     */
    private function credentials(): array
    {
        $json = str_starts_with(ltrim($this->credentials), '{')
            ? $this->credentials
            : (is_file($this->credentials) ? file_get_contents($this->credentials) : false);
        $data = $json === false ? null : json_decode($json, true);

        if (! is_array($data) || ! is_string($data['client_email'] ?? null) || ! is_string($data['private_key'] ?? null)) {
            throw new RuntimeException('FCM: the credentials must be a service-account JSON file or its contents.');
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
