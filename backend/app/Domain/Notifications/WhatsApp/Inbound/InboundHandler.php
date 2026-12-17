<?php

namespace App\Domain\Notifications\WhatsApp\Inbound;

use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\WhatsApp\MessageText;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppInboundMessage;
use App\Domain\Notifications\WhatsApp\OrderingEntry;
use App\Domain\Notifications\WhatsApp\ServiceReplies;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A customer's message: recorded once (Meta retries webhooks), it opens or extends the
 * free service window, then STOP / START are honoured and everything else goes to the
 * ordering entry. Opted-out numbers get nothing but the opt-out confirmation.
 */
final class InboundHandler
{
    public function __construct(
        private readonly OrderingEntry $ordering,
        private readonly ServiceReplies $replies,
    ) {}

    public function handle(InboundMessage $message, ?string $profileName = null): void
    {
        $recorded = $this->record($message, $profileName);
        if ($recorded === null) {
            return;
        }

        [$contact, $isFirstMessage] = $recorded;
        $locale = $this->locale($contact, $message);

        if (MessageText::is($message->text, $this->keywords('stop'))) {
            if (! $contact->isOptedOut()) {
                $this->setOptIn($contact, false);
                $this->replies->text($contact, 'whatsapp.opt_out', __('whatsapp.opt_out', [], $locale));
            }

            return;
        }

        if ($contact->isOptedOut()) {
            if (MessageText::is($message->text, $this->keywords('start'))) {
                $this->setOptIn($contact, true);
                $this->replies->text($contact, 'whatsapp.opt_in', __('whatsapp.opt_in', [], $locale));
            }

            return;
        }

        $this->ordering->respond($contact, $message, $locale, $isFirstMessage);
    }

    /**
     * Stores the message and updates its contact, or null when this message id was
     * already handled.
     *
     * @return array{0: WhatsAppContact, 1: bool}|null
     */
    private function record(InboundMessage $message, ?string $profileName): ?array
    {
        if (WhatsAppInboundMessage::query()->where('wa_message_id', $message->id)->exists()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($message, $profileName): array {
                $contact = WhatsAppContact::query()->lockForUpdate()->firstOrNew(['phone' => $message->phone()]);
                $isFirstMessage = ! $contact->exists || $contact->last_inbound_at === null;

                $contact->wa_id = $message->waId;
                if ($profileName !== null && $profileName !== '') {
                    $contact->profile_name = mb_substr($profileName, 0, 120);
                }
                if ($contact->last_inbound_at === null || $message->sentAt->gt($contact->last_inbound_at)) {
                    $contact->last_inbound_at = $message->sentAt;
                }
                if ($message->isAdEntry() && ($contact->ctwa_entry_at === null || $message->sentAt->gt($contact->ctwa_entry_at))) {
                    $contact->ctwa_entry_at = $message->sentAt;
                }
                $contact->locale = MessageText::language($message->text) ?? $contact->locale;
                $contact->user_id ??= User::query()->where('phone', $message->phone())->value('id');
                $contact->save();

                WhatsAppInboundMessage::create([
                    'wa_message_id' => $message->id,
                    'whatsapp_contact_id' => $contact->id,
                    'type' => $message->type,
                    'body' => $message->replyId ?? ($message->text === null ? null : mb_substr($message->text, 0, 4096)),
                    'meta' => $message->referral === null ? null : ['referral' => $message->referral],
                    'received_at' => $message->sentAt,
                ]);

                return [$contact, $isFirstMessage];
            });
        } catch (UniqueConstraintViolationException) {
            // The same message arrived twice at once: the other delivery handles it.
            return null;
        }
    }

    private function locale(WhatsAppContact $contact, InboundMessage $message): string
    {
        $locale = MessageText::language($message->text)
            ?? $contact->locale
            ?? $contact->user->locale
            ?? config('whatsapp.default_locale');

        return in_array($locale, ['ar', 'en'], true) ? $locale : 'ar';
    }

    private function setOptIn(WhatsAppContact $contact, bool $optedIn): void
    {
        $contact->forceFill(['opted_out_at' => $optedIn ? null : now()])->save();

        if ($contact->user_id !== null) {
            Customer::query()->where('user_id', $contact->user_id)->update(['wa_opt_in' => $optedIn]);
        }
    }

    /**
     * @return list<string>
     */
    private function keywords(string $kind): array
    {
        $keywords = config('whatsapp.keywords.'.$kind, []);

        return is_array($keywords) ? array_values(array_filter($keywords, 'is_string')) : [];
    }
}
