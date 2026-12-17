<?php

namespace App\Domain\Notifications\WhatsApp;

use App\Domain\Branches\Models\Company;
use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppContact;
use Closure;

/**
 * Free-form answers inside the customer service window (menu, ordering link, opt-out
 * confirmations). Each one is logged in notification_logs as a free service message, so
 * the cost report shows WhatsApp ordering traffic at zero.
 */
final class ServiceReplies
{
    public function __construct(private readonly WhatsAppGateway $gateway) {}

    public function text(WhatsAppContact $contact, string $event, string $body): WhatsAppSendResult
    {
        return $this->send($contact, $event, fn (WhatsAppGateway $g) => $g->sendText($contact->phone, $body));
    }

    /**
     * @param  array<string, mixed>  $interactive
     */
    public function interactive(WhatsAppContact $contact, string $event, array $interactive): WhatsAppSendResult
    {
        return $this->send($contact, $event, fn (WhatsAppGateway $g) => $g->sendInteractive($contact->phone, $interactive), [
            'interactive' => $interactive['type'] ?? null,
        ]);
    }

    /** The company this business number orders for: WHATSAPP_COMPANY_ID, else the first one. */
    public static function companyId(): ?int
    {
        $configured = config('whatsapp.company_id');
        if (is_numeric($configured)) {
            return (int) $configured;
        }

        $first = Company::query()->orderBy('id')->value('id');

        return is_numeric($first) ? (int) $first : null;
    }

    /**
     * @param  Closure(WhatsAppGateway): WhatsAppSendResult  $send
     * @param  array<string, mixed>  $meta
     */
    private function send(WhatsAppContact $contact, string $event, Closure $send, array $meta = []): WhatsAppSendResult
    {
        $result = $send($this->gateway);

        NotificationLog::create([
            'company_id' => self::companyId(),
            'user_id' => $contact->user_id,
            'event' => $event,
            'channel' => NotificationChannel::WhatsApp,
            'category' => MessageCategory::Service,
            'status' => $result->ok ? DeliveryStatus::Sent : DeliveryStatus::Failed,
            'recipient' => $contact->phone,
            'provider_message_id' => $result->messageId,
            'cost_minor' => 0,
            'currency' => (string) config('whatsapp.currency'),
            'reason' => $result->ok ? null : mb_substr((string) $result->error, 0, 255),
            'meta' => array_filter([...$meta, 'error_code' => $result->errorCode], fn ($v) => $v !== null) ?: null,
            'sent_at' => $result->ok ? now() : null,
            'failed_at' => $result->ok ? null : now(),
        ]);

        return $result;
    }
}
