<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Notifications\WhatsApp\Jobs\ProcessWhatsAppWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Meta's WhatsApp webhook. GET answers the subscription handshake; POST accepts only
 * bodies signed with the app secret (X-Hub-Signature-256, constant-time compare), queues
 * the work and answers 200 at once, so Meta does not retry while we process.
 *
 * Replays: Meta signs the body only (no timestamp header), so a captured delivery stays
 * validly signed. An identical body seen within REPLAY_WINDOW_HOURS is acknowledged but
 * not queued again; beyond that, the job itself ignores message ids it already stored
 * and status updates that would move backwards.
 */
class WhatsAppWebhookController extends Controller
{
    public const REPLAY_WINDOW_HOURS = 24;

    public function verify(Request $request): Response
    {
        // PHP turns the dots of hub.mode etc. into underscores.
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $token = $request->query('hub_verify_token', $request->query('hub.verify_token'));
        $challenge = $request->query('hub_challenge', $request->query('hub.challenge'));
        $expected = (string) config('whatsapp.cloud.verify_token');

        abort_unless(
            $mode === 'subscribe' && $expected !== '' && is_string($token) && hash_equals($expected, $token) && is_string($challenge),
            403,
        );

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function receive(Request $request): JsonResponse
    {
        $body = $request->getContent();
        abort_unless($this->signedByMeta($body, $request->header('X-Hub-Signature-256')), 403);

        $payload = json_decode($body, true);
        abort_unless(is_array($payload), 400);

        if (! Cache::add('whatsapp-webhook:'.hash('sha256', $body), 1, now()->addHours(self::REPLAY_WINDOW_HOURS))) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        /** @var array<string, mixed> $payload */
        ProcessWhatsAppWebhook::dispatch($payload);

        return response()->json(['received' => true]);
    }

    private function signedByMeta(string $body, ?string $header): bool
    {
        $secret = (string) config('whatsapp.cloud.app_secret');
        if ($secret === '' || $header === null || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $body, $secret), strtolower(substr($header, 7)));
    }
}
