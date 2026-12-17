<?php

namespace App\Domain\Notifications\WhatsApp;

/**
 * Sends WhatsApp messages through the official Meta Cloud API. Drivers: log (dev/test)
 * and cloud. Phone numbers are E.164 with the leading +.
 */
interface WhatsAppGateway
{
    /** A free-form text. Only delivered inside an open customer service window. */
    public function sendText(string $to, string $body, bool $previewUrl = false): WhatsAppSendResult;

    /**
     * An approved template.
     *
     * @param  list<string>  $bodyParams  values for {{1}}, {{2}} … in the body
     * @param  list<array{type: string, sub_type?: string, index?: int, parameters: list<array<string, mixed>>}>  $components  extra components (buttons, header), Cloud API shape
     */
    public function sendTemplate(string $to, string $name, string $language, array $bodyParams = [], array $components = []): WhatsAppSendResult;

    /**
     * An interactive message (reply buttons, list, or cta_url), Cloud API shape:
     * the value of the request's "interactive" field.
     *
     * @param  array<string, mixed>  $interactive
     */
    public function sendInteractive(string $to, array $interactive): WhatsAppSendResult;
}
