<?php

namespace App\Domain\Notifications\WhatsApp\Inbound;

use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use Carbon\CarbonImmutable;

/**
 * Delivery receipts: moves the matching notification_logs row (by provider message id)
 * through sent → delivered → read, or to failed, and prices it from the webhook's
 * `pricing` object. Receipts arrive out of order and more than once, so a status never
 * moves backwards and replays change nothing.
 */
final class StatusUpdater
{
    private const array RANK = ['sent' => 1, 'delivered' => 2, 'read' => 3];

    /**
     * @param  array<string, mixed>  $status  one entry of a webhook's `statuses` array
     */
    public function apply(array $status): void
    {
        $id = $status['id'] ?? null;
        $state = $status['status'] ?? null;
        if (! is_string($id) || $id === '' || ! is_string($state)) {
            return;
        }

        $log = NotificationLog::query()
            ->where('provider_message_id', $id)
            ->where('channel', NotificationChannel::WhatsApp->value)
            ->first();
        if ($log === null) {
            return;
        }

        $at = is_numeric($status['timestamp'] ?? null)
            ? CarbonImmutable::createFromTimestampUTC((int) $status['timestamp'])
            : CarbonImmutable::now('UTC');

        match ($state) {
            'sent', 'delivered', 'read' => $this->advance($log, $state, $at),
            'failed' => $this->fail($log, $status, $at),
            default => null,
        };

        $pricing = $status['pricing'] ?? null;
        if (is_array($pricing)) {
            $log->cost_minor = $this->cost($pricing);
            $log->currency = (string) config('whatsapp.currency');
            $log->meta = [...($log->meta ?? []), 'pricing' => array_intersect_key($pricing, array_flip(['billable', 'category', 'pricing_model', 'type']))];
        }

        $log->save();
    }

    private function advance(NotificationLog $log, string $state, CarbonImmutable $at): void
    {
        $log->sent_at ??= $at;
        if ($state === 'delivered' || $state === 'read') {
            $log->delivered_at ??= $at;
        }
        if ($state === 'read') {
            $log->read_at ??= $at;
        }

        $current = self::RANK[$log->status->value] ?? 0;
        if ($log->status !== DeliveryStatus::Failed && self::RANK[$state] > $current) {
            $log->status = DeliveryStatus::from($state);
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function fail(NotificationLog $log, array $status, CarbonImmutable $at): void
    {
        $log->status = DeliveryStatus::Failed;
        $log->failed_at ??= $at;

        $error = $status['errors'][0] ?? null;
        if (is_array($error)) {
            $message = $error['error_data']['details'] ?? $error['message'] ?? $error['title'] ?? null;
            if (is_string($message)) {
                $log->reason = mb_substr($message, 0, 255);
            }
            if (is_numeric($error['code'] ?? null)) {
                $log->meta = [...($log->meta ?? []), 'error_code' => (int) $error['code']];
            }
        }
    }

    /**
     * Minor units: 0 when Meta does not bill the message (service window, free entry
     * point), otherwise the configured rate for its category.
     *
     * @param  array<string, mixed>  $pricing
     */
    private function cost(array $pricing): int
    {
        $billable = $pricing['billable'] ?? true;
        $type = is_string($pricing['type'] ?? null) ? $pricing['type'] : '';
        if ($billable === false || str_starts_with($type, 'free')) {
            return 0;
        }

        $category = strtolower(is_string($pricing['category'] ?? null) ? $pricing['category'] : '');
        $rates = (array) config('whatsapp.rates', []);

        foreach (['marketing', 'utility', 'authentication', 'service'] as $known) {
            if (str_starts_with($category, $known)) {
                return (int) ($rates[$known] ?? 0);
            }
        }

        // referral_conversion (ad entry point) and anything Meta adds later: not billed here.
        return 0;
    }
}
