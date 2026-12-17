<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\WhatsApp\ApprovedTemplate;

/**
 * Everything the channel choice depends on, gathered up front so the choice
 * itself (ChannelSelector) is a pure function of these facts.
 */
final readonly class ChannelFacts
{
    /**
     * @param  array<string, int>  $rates  WhatsApp template cost per category, minor units
     */
    public function __construct(
        public bool $inAppSurface,
        public bool $urgent,
        public bool $pushAllowed,
        public int $pushDevices,
        public bool $whatsappAvailable,
        public bool $whatsappAllowed,
        public ?string $phone,
        public bool $canMessage,
        public bool $windowOpen,
        public bool $hasWhatsAppText,
        public bool $paidAllowed,
        public ?ApprovedTemplate $template,
        public bool $emailAllowed,
        public ?string $email,
        public array $rates = [],
        public string $currency = 'SAR',
    ) {}
}
