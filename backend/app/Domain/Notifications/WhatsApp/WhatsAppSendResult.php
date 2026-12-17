<?php

namespace App\Domain\Notifications\WhatsApp;

final readonly class WhatsAppSendResult
{
    private function __construct(
        public bool $ok,
        public ?string $messageId,
        public ?string $error,
        /** Meta error code, when the API gave one (131047: window closed, 131026: undeliverable …). */
        public ?int $errorCode,
    ) {}

    public static function sent(string $messageId): self
    {
        return new self(true, $messageId, null, null);
    }

    public static function failed(string $error, ?int $errorCode = null): self
    {
        return new self(false, null, $error, $errorCode);
    }
}
