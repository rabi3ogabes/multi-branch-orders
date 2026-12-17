<?php

namespace App\Domain\Notifications\Router;

/**
 * A notification's words in one language, for every channel: the push
 * title and body, the WhatsApp service text, the approved template's body
 * values, and the e-mail.
 */
final readonly class NotificationContent
{
    /**
     * @param  list<string>  $templateParams  values for the template's {{1}}, {{2}} …
     * @param  list<string>  $mailLines  paragraphs of the e-mail, after the title
     */
    public function __construct(
        public string $title,
        public string $body,
        public ?string $whatsappText = null,
        public array $templateParams = [],
        public array $mailLines = [],
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
    ) {}
}
