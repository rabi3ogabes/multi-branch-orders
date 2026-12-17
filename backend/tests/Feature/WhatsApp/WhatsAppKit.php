<?php

namespace Tests\Feature\WhatsApp;

use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppSendResult;
use Illuminate\Testing\TestResponse;

/**
 * Builds Meta webhook payloads, posts them signed, and records what the platform sends
 * back instead of calling the Cloud API.
 */
final class WhatsAppKit implements WhatsAppGateway
{
    public const string SECRET = 'test-app-secret';

    public const string PHONE_NUMBER_ID = '1098765432';

    /** @var list<array{to: string, type: string, content: array<string, mixed>, id: string}> */
    public array $sent = [];

    private int $seq = 0;

    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppSendResult
    {
        return $this->record($to, 'text', ['body' => $body]);
    }

    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], array $components = []): WhatsAppSendResult
    {
        return $this->record($to, 'template', ['name' => $name, 'language' => $language, 'body_params' => $bodyParams]);
    }

    public function sendInteractive(string $to, array $interactive): WhatsAppSendResult
    {
        return $this->record($to, 'interactive', $interactive);
    }

    /** @return array{to: string, type: string, content: array<string, mixed>, id: string}|null */
    public function last(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }

    /** The URL of the last cta_url button sent. */
    public function lastLink(): ?string
    {
        return $this->last()['content']['action']['parameters']['url'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function record(string $to, string $type, array $content): WhatsAppSendResult
    {
        $id = 'wamid.test.'.(++$this->seq);
        $this->sent[] = ['to' => $to, 'type' => $type, 'content' => $content, 'id' => $id];

        return WhatsAppSendResult::sent($id);
    }

    /**
     * A webhook body with one message.
     *
     * @param  array<string, mixed>  $message  merged into the message (type, text, interactive, referral …)
     * @return array<string, mixed>
     */
    public static function messagePayload(array $message, string $waId = '966501234567', ?string $name = 'Sara'): array
    {
        static $n = 0;

        return self::envelope([
            'contacts' => [['wa_id' => $waId, 'profile' => ['name' => $name]]],
            'messages' => [[
                'from' => $waId,
                'id' => 'wamid.in.'.(++$n).'.'.bin2hex(random_bytes(4)),
                'timestamp' => (string) now()->getTimestamp(),
                ...$message,
            ]],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function textPayload(string $text, string $waId = '966501234567', ?string $name = 'Sara'): array
    {
        return self::messagePayload(['type' => 'text', 'text' => ['body' => $text]], $waId, $name);
    }

    /**
     * @return array<string, mixed>
     */
    public static function replyPayload(string $replyId, string $title, string $waId = '966501234567'): array
    {
        return self::messagePayload([
            'type' => 'interactive',
            'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => $replyId, 'title' => $title]],
        ], $waId);
    }

    /**
     * @param  array<string, mixed>  $extra  pricing, errors …
     * @return array<string, mixed>
     */
    public static function statusPayload(string $messageId, string $status, int $timestamp, array $extra = []): array
    {
        return self::envelope([
            'statuses' => [[
                'id' => $messageId,
                'status' => $status,
                'timestamp' => (string) $timestamp,
                'recipient_id' => '966501234567',
                ...$extra,
            ]],
        ]);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    public static function envelope(array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '123456789',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['display_phone_number' => '966500000000', 'phone_number_id' => self::PHONE_NUMBER_ID],
                        ...$value,
                    ],
                ]],
            ]],
        ];
    }

    public static function sign(string $body, string $secret = self::SECRET): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function post(array $payload): TestResponse
    {
        $body = (string) json_encode($payload);

        return test()->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => self::sign($body),
        ], $body);
    }
}
