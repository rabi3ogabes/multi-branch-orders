<?php

namespace App\Domain\Marketing\Broadcasts;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\DatabaseCampaignCatalog;
use App\Domain\Marketing\Campaigns\MarketingMessage;
use App\Domain\Marketing\Campaigns\MarketingSender;
use App\Domain\Marketing\Campaigns\SendGate;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\CustomerStat;
use App\Domain\Marketing\Segments\SegmentQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends due broadcasts (marketing:broadcasts, every minute). A scheduled
 * broadcast whose time has come is claimed (→ sending, audience counted),
 * then its audience is walked in customer-id order, a chunk at a time, up to
 * `marketing.broadcasts.per_tick` messages per tick; the cursor lets the next
 * tick carry on. Every message goes through MarketingSender, so caps, quiet
 * hours and opt-outs apply to broadcasts too.
 *
 * A/B: each customer gets one variant (VariantPicker: deterministic,
 * weighted). A variant with a reward mints a personal coupon, but only once
 * SendGate says the message will go out.
 */
final class BroadcastRunner
{
    public const DEDUPE_KEY = 'broadcast';

    public function __construct(
        private readonly MarketingSender $sender,
        private readonly SendGate $gate,
        private readonly SegmentQuery $segments,
        private readonly RewardIssuer $rewards,
        private readonly DatabaseCampaignCatalog $catalog,
    ) {}

    /**
     * @return array{started: int, sent: int, skipped: int, finished: int}
     */
    public function tick(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $tally = ['started' => 0, 'sent' => 0, 'skipped' => 0, 'finished' => 0];

        Broadcast::query()
            ->where('status', BroadcastStatus::Scheduled->value)
            ->where('scheduled_at', '<=', $now)
            ->orderBy('scheduled_at')
            ->get()
            ->each(function (Broadcast $broadcast) use ($now, &$tally): void {
                if ($this->claim($broadcast, $now)) {
                    $tally['started']++;
                }
            });

        $budget = max(1, (int) config('marketing.broadcasts.per_tick', 2000));

        foreach (Broadcast::query()->where('status', BroadcastStatus::Sending->value)->orderBy('started_at')->orderBy('id')->get() as $broadcast) {
            if ($budget <= 0) {
                break;
            }

            $result = $this->advance($broadcast, $budget, $now);
            $budget -= $result['sent'] + $result['skipped'];
            $tally['sent'] += $result['sent'];
            $tally['skipped'] += $result['skipped'];
            $tally['finished'] += $result['finished'] ? 1 : 0;
        }

        return $tally;
    }

    /** Sends now: a draft or scheduled broadcast is scheduled for this minute. */
    public function sendNow(Broadcast $broadcast): void
    {
        if (! $broadcast->status->isEditable()) {
            return;
        }

        $broadcast->forceFill(['status' => BroadcastStatus::Scheduled, 'scheduled_at' => CarbonImmutable::now()])->save();
    }

    public function cancel(Broadcast $broadcast): void
    {
        if (! $broadcast->status->isCancellable()) {
            return;
        }

        $broadcast->forceFill(['status' => BroadcastStatus::Cancelled, 'finished_at' => CarbonImmutable::now()])->save();
    }

    /**
     * Who the broadcast goes to: its segment, within its brand's customers
     * when it belongs to a brand.
     *
     * @return Builder<Customer>
     */
    public function audience(Broadcast $broadcast): Builder
    {
        return $this->segments->customers($broadcast->company_id, self::definition($broadcast));
    }

    /**
     * @return array<string, mixed>
     */
    public static function definition(Broadcast $broadcast): array
    {
        $definition = $broadcast->segment ?? [];
        if ($broadcast->brand_id !== null) {
            $definition['brand_id'] = $broadcast->brand_id;
        }

        return $definition;
    }

    /**
     * One customer's message: their variant, its coupon if it has a reward
     * and the message may go out, then MarketingSender.
     */
    public function deliver(Broadcast $broadcast, Customer $customer, ?CustomerStat $stat = null): SendOutcome
    {
        if ($broadcast->status === BroadcastStatus::Cancelled) {
            return SendOutcome::Disabled;
        }

        $variant = VariantPicker::pick($broadcast->variants, $broadcast->id, $customer->id);
        $campaign = $this->config($broadcast, $variant);
        $stat ??= CustomerStat::query()->where('customer_id', $customer->id)->where('company_id', $broadcast->company_id)->first();

        $message = new MarketingMessage(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: self::DEDUPE_KEY,
            link: $broadcast->link,
            brandId: $broadcast->brand_id,
            branchId: $stat?->home_branch_id,
            variant: $variant['key'] ?? null,
        );

        if ($campaign->reward !== null && $this->gate->check($message)->allowed()) {
            $coupon = $this->rewards->issue($customer, $campaign->reward, 'broadcast', $broadcast->brand_id);
            $message = new MarketingMessage(
                campaign: $campaign,
                customer: $customer,
                dedupeKey: self::DEDUPE_KEY,
                vars: ['code' => $coupon->code],
                link: $broadcast->link,
                brandId: $broadcast->brand_id,
                branchId: $stat?->home_branch_id,
                couponId: $coupon->id,
                variant: $variant['key'] ?? null,
            );
        }

        return $this->sender->send($message);
    }

    /**
     * The campaign a broadcast variant is sent as. Its id is the broadcast's.
     *
     * @param  array<string, mixed>|null  $variant
     */
    public function config(Broadcast $broadcast, ?array $variant): CampaignConfig
    {
        $reward = $variant['reward'] ?? null;
        $copy = $variant['copy'] ?? [];

        return new CampaignConfig(
            id: $broadcast->id,
            trigger: CampaignTrigger::Broadcast,
            companyId: $broadcast->company_id,
            brandId: $broadcast->brand_id,
            enabled: $broadcast->status !== BroadcastStatus::Cancelled,
            cooldownHours: 0,
            params: ['channel' => $broadcast->channel],
            reward: DatabaseCampaignCatalog::reward(is_array($reward) ? $reward : null),
            copy: $this->catalog->copy(CampaignTrigger::Broadcast, is_array($copy) ? $copy : []),
        );
    }

    private function claim(Broadcast $broadcast, CarbonImmutable $now): bool
    {
        $claimed = Broadcast::query()
            ->whereKey($broadcast->id)
            ->where('status', BroadcastStatus::Scheduled->value)
            ->update([
                'status' => BroadcastStatus::Sending->value,
                'started_at' => $now,
                'cursor' => 0,
                'audience_count' => $this->audience($broadcast)->count(),
                'updated_at' => $now,
            ]);

        return $claimed === 1;
    }

    /**
     * @return array{sent: int, skipped: int, finished: bool}
     */
    private function advance(Broadcast $broadcast, int $budget, CarbonImmutable $now): array
    {
        $chunk = max(1, (int) config('marketing.broadcasts.chunk', 200));
        $sent = 0;
        $skipped = 0;

        while ($budget > 0) {
            // Cancelled from the admin mid-run: stop where it got to.
            if (Broadcast::query()->whereKey($broadcast->id)->value('status') === BroadcastStatus::Cancelled->value) {
                return ['sent' => $sent, 'skipped' => $skipped, 'finished' => false];
            }

            $customers = $this->audience($broadcast)
                ->where('customers.id', '>', $broadcast->cursor)
                ->orderBy('customers.id')
                ->limit(min($chunk, $budget))
                ->with('user')
                ->get();

            if ($customers->isEmpty()) {
                $broadcast->forceFill(['status' => BroadcastStatus::Sent, 'finished_at' => $now])->save();

                return ['sent' => $sent, 'skipped' => $skipped, 'finished' => true];
            }

            $stats = CustomerStat::query()
                ->where('company_id', $broadcast->company_id)
                ->whereIn('customer_id', $customers->modelKeys())
                ->get()
                ->keyBy('customer_id');

            $chunkSent = 0;
            $chunkSkipped = 0;
            foreach ($customers as $customer) {
                $stat = $stats->get($customer->id);
                $outcome = $this->deliver($broadcast, $customer, $stat instanceof CustomerStat ? $stat : null);
                $outcome === SendOutcome::Sent ? $chunkSent++ : $chunkSkipped++;
                $budget--;
            }

            $sent += $chunkSent;
            $skipped += $chunkSkipped;
            $broadcast->forceFill([
                'cursor' => (int) $customers->last()->id,
                'sent_count' => $broadcast->sent_count + $chunkSent,
                'skipped_count' => $broadcast->skipped_count + $chunkSkipped,
            ])->save();
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'finished' => false];
    }
}
