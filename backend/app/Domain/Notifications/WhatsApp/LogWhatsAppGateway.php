<?php

namespace App\Domain\Notifications\WhatsApp;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Development and test driver: writes every message to the log instead of sending it,
 * and answers with a made-up WhatsApp message id.
 */
final class LogWhatsAppGateway implements WhatsAppGateway
{
    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppSendResult
    {
        return $this->log($to, 'text', ['body' => $body, 'preview_url' => $previewUrl]);
    }

    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], array $components = []): WhatsAppSendResult
    {
        return $this->log($to, 'template', [
            'name' => $name,
            'language' => $language,
            'body_params' => $bodyParams,
            'components' => $components,
        ]);
    }

    public function sendInteractive(string $to, array $interactive): WhatsAppSendResult
    {
        return $this->log($to, 'interactive', $interactive);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function log(string $to, string $type, array $content): WhatsAppSendResult
    {
        $id = 'wamid.log.'.Str::lower((string) Str::ulid());

        Log::info('WhatsApp '.$type.' to '.$to, ['id' => $id, 'to' => $to, 'type' => $type, 'content' => $content]);

        return WhatsAppSendResult::sent($id);
    }
}
