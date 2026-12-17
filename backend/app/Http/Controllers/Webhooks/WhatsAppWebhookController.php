<?php

namespace App\Http\Controllers\Webhooks;

use App\Domain\Notifications\WhatsApp\Jobs\ProcessWhatsAppWebhook;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Meta's WhatsApp webhook. GET answers the subscription handshake; POST accepts only
 * bodies signed with the app secret (X-Hub-Signature-256), queues the work and answers
 * 200 at once, so Meta does not retry while we process.
 */
class WhatsAppWebhookController extends Controller
{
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
