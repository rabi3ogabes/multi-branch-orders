<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use Carbon\CarbonImmutable;

/**
 * The service window from `whatsapp_contacts`: 24 hours after the last inbound message,
 * or 72 hours after a click-to-WhatsApp ad entry, whichever ends later.
 */
final class DatabaseConversationWindow implements ConversationWindow
{
    public function openUntil(string $phone): ?CarbonImmutable
    {
        $contact = WhatsAppContact::query()->where('phone', $phone)->first();

        return $contact === null ? null : self::closesAt($contact);
    }

    public function isOpen(string $phone): bool
    {
        return $this->openUntil($phone) !== null;
    }

    public function canMessage(string $phone): bool
    {
        return ! WhatsAppContact::query()->where('phone', $phone)->whereNotNull('opted_out_at')->exists();
    }

    /** When this contact's window closes, or null if it is closed now. */
    public static function closesAt(WhatsAppContact $contact): ?CarbonImmutable
    {
        $ends = array_filter([
            $contact->last_inbound_at?->addHours((int) config('whatsapp.window.service_hours', 24)),
            $contact->ctwa_entry_at?->addHours((int) config('whatsapp.window.ctwa_hours', 72)),
        ]);

        if ($ends === []) {
            return null;
        }

        $end = max($ends);

        return $end->isFuture() ? $end->utc() : null;
    }
}
