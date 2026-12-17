<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\CartSnapshot;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Abandoned cart: a saved cart (PUT /me/cart) left untouched for
 * `after_minutes`, with no order for that brand since, gets one reminder.
 * Dedupe per brand and cart version ("cart:{brand}:{updated_at}"), so a cart
 * the customer touches again can be recalled again (the campaign cooldown,
 * 24 h by default, still applies). Carts older than a day are left alone.
 * The router uses WhatsApp only inside an open service window.
 *
 * Vars: name, brand, items (units). Link /b/{slug}?cart=1.
 */
final class AbandonedCartTrigger implements Trigger
{
    public const MAX_AGE_HOURS = 24;

    public function __construct(private readonly TriggerDelivery $delivery) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        CartSnapshot::query()
            ->with(['brand', 'customer.user'])
            ->whereBetween('updated_at', [$now->subHours(self::MAX_AGE_HOURS), $now])
            ->chunkById(200, function ($snapshots) use ($now, &$sent) {
                foreach ($snapshots as $snapshot) {
                    /** @var CartSnapshot $snapshot */
                    if ($this->handle($snapshot, $now)) {
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    private function handle(CartSnapshot $snapshot, CarbonImmutable $now): bool
    {
        $campaign = $this->delivery->campaign(CampaignTrigger::AbandonedCart, $snapshot->company_id, $snapshot->brand_id);
        if ($campaign === null || ! $snapshot->brand->is_active) {
            return false;
        }

        $after = max(1, (int) ($campaign->params['after_minutes'] ?? 30));
        if ($snapshot->updated_at->addMinutes($after)->greaterThan($now)) {
            return false;
        }

        $ordered = Order::withoutGlobalScopes()
            ->where('customer_id', $snapshot->customer_id)
            ->where('brand_id', $snapshot->brand_id)
            ->where('created_at', '>=', $snapshot->updated_at)
            ->exists();
        if ($ordered) {
            return false;
        }

        $customer = $snapshot->customer;
        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: 'cart:'.$snapshot->brand_id.':'.$snapshot->updated_at->getTimestamp(),
            vars: [
                'brand' => TriggerDelivery::brandName($snapshot->brand, $customer),
                'items' => $snapshot->units(),
            ],
            link: '/b/'.$snapshot->brand->slug.'?cart=1',
            brandId: $snapshot->brand_id,
            branchId: $snapshot->branch_id,
            reward: $campaign->reward,
            variants: $campaign->reward === null ? [] : ['reward'],
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }
}
