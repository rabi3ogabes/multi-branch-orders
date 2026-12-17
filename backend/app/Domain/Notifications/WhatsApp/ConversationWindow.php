<?php

namespace App\Domain\Notifications\WhatsApp;

use Carbon\CarbonImmutable;

/**
 * The customer service window per phone: 24 hours after the customer's last inbound
 * message, or 72 hours after they arrived from a click-to-WhatsApp ad (CTWA free entry
 * point). Inside it, service replies and utility templates are free.
 */
interface ConversationWindow
{
    /** When the free window closes, or null if it is not open now. */
    public function openUntil(string $phone): ?CarbonImmutable;

    public function isOpen(string $phone): bool;

    /** False once the customer replied STOP (until they reply START). */
    public function canMessage(string $phone): bool;
}
