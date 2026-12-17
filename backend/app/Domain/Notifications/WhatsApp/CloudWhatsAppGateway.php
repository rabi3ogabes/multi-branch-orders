<?php

namespace App\Domain\Notifications\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Response;

/**
 * Meta's WhatsApp Cloud API: POST /{version}/{phone_number_id}/messages with the system
 * user's bearer token. Never throws for an API refusal; the result carries Meta's error
 * message and code (131047: outside the service window, 131026: undeliverable,
 * 131050: the user stopped marketing messages, 132001: template missing …).
 */
final class CloudWhatsAppGateway implements WhatsAppGateway
{
    public function __construct(
        private readonly Http $http,
        private readonly string $graphUrl,
        private readonly string $apiVersion,
        private readonly string $phoneNumberId,
        private readonly string $accessToken,
        private readonly int $timeoutSeconds = 10,
    ) {}

    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppSendResult
    {
        return $this->send($to, 'text', ['body' => $body, 'preview_url' => $previewUrl]);
    }

    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], array $components = []): WhatsAppSendResult
    {
        if ($bodyParams !== []) {
            $components = [
                [
                    'type' => 'body',
                    'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => $value], $bodyParams),
                ],
                ...$components,
            ];
        }

        $template = ['name' => $name, 'language' => ['code' => $language]];
        if ($components !== []) {
            $template['components'] = $components;
        }

        return $this->send($to, 'template', $template);
    }

    public function sendInteractive(string $to, array $interactive): WhatsAppSendResult
    {
        return $this->send($to, 'interactive', $interactive);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function send(string $to, string $type, array $content): WhatsAppSendResult
    {
        if ($this->phoneNumberId === '' || $this->accessToken === '') {
            return WhatsAppSendResult::failed('WhatsApp Cloud API is not configured (phone number id or access token missing).');
        }

        $url = rtrim($this->graphUrl, '/').'/'.$this->apiVersion.'/'.$this->phoneNumberId.'/messages';

        try {
            $response = $this->http->withToken($this->accessToken)
                ->acceptJson()
                ->timeout($this->timeoutSeconds)
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => ltrim($to, '+'),
                    'type' => $type,
                    $type => $content,
                ]);
        } catch (ConnectionException $e) {
            return WhatsAppSendResult::failed('WhatsApp Cloud API unreachable: '.$e->getMessage());
        }

        $id = $response->json('messages.0.id');
        if ($response->successful() && is_string($id) && $id !== '') {
            return WhatsAppSendResult::sent($id);
        }

        return $this->failure($response);
    }

    private function failure(Response $response): WhatsAppSendResult
    {
        $error = $response->json('error');
        if (! is_array($error)) {
            return WhatsAppSendResult::failed('WhatsApp Cloud API answered HTTP '.$response->status().'.');
        }

        $message = is_string($error['message'] ?? null) ? $error['message'] : 'WhatsApp Cloud API error';
        $details = $error['error_data']['details'] ?? null;
        if (is_string($details) && $details !== '' && ! str_contains($message, $details)) {
            $message .= ': '.$details;
        }

        $code = $error['code'] ?? null;

        return WhatsAppSendResult::failed($message, is_numeric($code) ? (int) $code : null);
    }
}
