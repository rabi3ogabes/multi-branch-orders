<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * The platform's MarketingSender. The checks are SendGate's (rules in
 * SendPolicy); a message in quiet hours is re-queued as a delayed
 * RetryMarketingMessage for the window's end, when every check runs again.
 * A message that passes is recorded in campaign_messages first (the unique
 * keys stop a racing duplicate), then routed as a Marketing notification.
 *
 * Broadcast campaigns (trigger Broadcast) carry the broadcast's id as their
 * CampaignConfig id; their messages are recorded against `broadcast_id`.
 */
final class DefaultMarketingSender implements MarketingSender
{
    public function __construct(
        private readonly SendGate $gate,
        private readonly NotificationRouter $router,
        private readonly MarketingNotification $notifications,
    ) {}

    public function send(MarketingMessage $message): SendOutcome
    {
        $now = CarbonImmutable::now();
        $verdict = $this->gate->check($message, $now);

        if ($verdict->outcome === SendOutcome::QuietHours && $verdict->retryAt !== null) {
            RetryMarketingMessage::dispatch(RetryMarketingMessage::payload($message), $verdict->retryAt)
                ->delay($verdict->retryAt);

            return SendOutcome::QuietHours;
        }

        if ($verdict->outcome !== null) {
            return $verdict->outcome;
        }

        $record = $this->record($message, $now);
        if ($record === null) {
            return SendOutcome::Duplicate;
        }

        $customer = $message->customer->loadMissing('user');
        $vars = [
            'name' => Str::of((string) $customer->user->name)->trim()->before(' ')->value(),
            ...$message->vars,
        ];

        $result = $this->router->route(
            $this->notifications->build($message, $record, $vars),
            new Recipient($customer->user, $this->gate->preferences($message)),
        );

        $outcome = $result->reached() ? SendOutcome::Sent : SendOutcome::Unreachable;
        $record->forceFill([
            'outcome' => $outcome,
            'channel' => $result->reachedBy?->value,
            'cost_minor' => $result->costMinor(),
            'sent_at' => $result->reached() ? $now : null,
            'meta' => [
                ...($record->meta ?? []),
                'notification_log_ids' => array_map(fn (NotificationLog $log) => $log->id, $result->logs),
            ],
        ])->save();

        return $outcome;
    }

    private function record(MarketingMessage $message, CarbonImmutable $now): ?CampaignMessage
    {
        $campaign = $message->campaign;
        $isBroadcast = $campaign->trigger === CampaignTrigger::Broadcast;

        try {
            return CampaignMessage::query()->create([
                'campaign_id' => $isBroadcast ? null : $campaign->id,
                'broadcast_id' => $isBroadcast ? $campaign->id : null,
                'customer_id' => $message->customer->id,
                'company_id' => $campaign->companyId,
                'brand_id' => $message->brandId ?? $campaign->brandId,
                'branch_id' => $message->branchId,
                'trigger' => $campaign->trigger,
                'variant' => $message->variant,
                'dedupe_key' => Str::limit($message->dedupeKey, 120, ''),
                'token' => CampaignMessage::newToken(),
                'coupon_id' => $message->couponId,
                'outcome' => SendOutcome::Unreachable,
                'link' => $message->link,
                'meta' => $message->vars === [] ? null : ['vars' => $message->vars],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
