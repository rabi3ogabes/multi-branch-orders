<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\PointsExpiry;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use Carbon\CarbonImmutable;

/**
 * Points expiring: `days_before` (default 7) a batch of points expires
 * (PointsExpiry, FIFO), remind the customer once per expiry date
 * (dedupe "expiring:{date}"). Company-wide campaign.
 *
 * Vars: name, points, date (dd/mm). Link /wallet.
 */
final class PointsExpiringTrigger implements Trigger
{
    public function __construct(
        private readonly TriggerDelivery $delivery,
        private readonly PointsExpiry $expiry,
    ) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        Customer::query()->with('user')->where('points', '>', 0)->chunkById(500, function ($customers) use ($now, &$sent) {
            foreach ($customers as $customer) {
                /** @var Customer $customer */
                if ($this->handle($customer, $now)) {
                    $sent++;
                }
            }
        });

        return $sent;
    }

    private function handle(Customer $customer, CarbonImmutable $now): bool
    {
        $companyId = $customer->homeCompanyId();
        $campaign = $companyId === null ? null : $this->delivery->campaign(CampaignTrigger::PointsExpiring, $companyId);
        if ($campaign === null) {
            return false;
        }

        $next = $this->expiry->next($customer, $now, max(1, (int) ($campaign->params['days_before'] ?? 7)));
        if ($next === null || $next['points'] <= 0) {
            return false;
        }

        $outcome = $this->delivery->deliver(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: 'expiring:'.$next['at']->toDateString(),
            vars: ['points' => $next['points'], 'date' => $next['at']->format('d/m')],
            link: '/wallet',
            now: $now,
        );

        return $outcome === SendOutcome::Sent;
    }
}
