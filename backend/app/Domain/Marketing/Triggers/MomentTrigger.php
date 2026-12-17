<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Triggers\Weather\WeatherProvider;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * Moments: schedule rules in each branch's local time. A rule
 * {kind: lunch|late_night|rainy, days: [1..7] (ISO, 1 = Monday), from, to
 * (HH:MM, `to` exclusive; may pass midnight)} matches while the clock is in
 * its window; a `rainy` rule also needs current precipitation at the branch
 * above its `min_mm` (default 0.2 mm, WeatherProvider).
 *
 * Audience: the branch's own customers (a delivered order there in the last
 * 90 days and none from the brand in the last 12 hours), while the branch
 * takes orders. One message per kind, brand and local day (dedupe
 * "moment:{kind}:{brand}:{date}"); the campaign cooldown (3 days by
 * default) keeps moments rare. marketing.idle_capacity_max_recipients caps
 * one branch's audience per run.
 *
 * Vars: name, brand, branch, kind (+ coupon vars). Link /b/{slug}.
 */
final class MomentTrigger implements Trigger
{
    public const KINDS = ['lunch', 'late_night', 'rainy'];

    public const DEFAULT_MIN_MM = 0.2;

    public const AUDIENCE_DAYS = 90;

    public function __construct(
        private readonly TriggerDelivery $delivery,
        private readonly WeatherProvider $weather,
        private readonly SettingsService $settings,
    ) {}

    public function run(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $this->delivery->fresh();
        $sent = 0;

        Branch::withoutGlobalScopes()->with('brand')->where('is_active', true)->orderBy('id')
            ->each(function (Branch $branch) use ($now, &$sent) {
                $sent += $this->handle($branch, $now);
            });

        return $sent;
    }

    public function handle(Branch $branch, CarbonImmutable $now): int
    {
        $campaign = $this->delivery->campaign(CampaignTrigger::Moment, $branch->company_id, $branch->brand_id);
        if ($campaign === null || ! $branch->brand->is_active || ! $branch->acceptsOrdersAt($now)) {
            return 0;
        }

        $kind = $this->matchingKind($branch, $campaign, $now);
        if ($kind === null) {
            return 0;
        }

        $local = $now->setTimezone($branch->timezone);
        $dedupe = 'moment:'.$kind.':'.$branch->brand_id.':'.$local->toDateString();
        $limit = max(1, (int) $this->settings->get('marketing.idle_capacity_max_recipients', $branch->settingScope(), 300));
        $sent = 0;

        foreach ($this->audience($branch, $now, $limit) as $customer) {
            $outcome = $this->delivery->deliver(
                campaign: $campaign,
                customer: $customer,
                dedupeKey: $dedupe,
                vars: [
                    'brand' => TriggerDelivery::brandName($branch->brand, $customer),
                    'branch' => (string) $branch->localized('name', TriggerDelivery::locale($customer)),
                    'kind' => $kind,
                ],
                link: '/b/'.$branch->brand->slug,
                brandId: $branch->brand_id,
                branchId: $branch->id,
                reward: $campaign->reward,
                variants: $campaign->reward === null ? ['kinds.'.$kind] : ['kinds_reward.'.$kind, 'kinds.'.$kind],
                now: $now,
            );
            if ($outcome === SendOutcome::Sent) {
                $sent++;
            }
        }

        return $sent;
    }

    /** The first rule matching now at this branch, if any. */
    public function matchingKind(Branch $branch, CampaignConfig $campaign, CarbonImmutable $now): ?string
    {
        $local = $now->setTimezone($branch->timezone);
        $time = $local->format('H:i');

        foreach ((array) ($campaign->params['rules'] ?? []) as $rule) {
            if (! is_array($rule) || ! in_array($rule['kind'] ?? null, self::KINDS, true)) {
                continue;
            }
            $days = array_map('intval', (array) ($rule['days'] ?? [1, 2, 3, 4, 5, 6, 7]));
            $from = (string) ($rule['from'] ?? '00:00');
            $to = (string) ($rule['to'] ?? '24:00');
            $inWindow = $from <= $to ? ($time >= $from && $time < $to) : ($time >= $from || $time < $to);

            // A window past midnight belongs to the day it started.
            $day = $from > $to && $time < $to ? $local->subDay()->dayOfWeekIso : $local->dayOfWeekIso;
            if (! $inWindow || ! in_array($day, $days, true)) {
                continue;
            }

            if ($rule['kind'] === 'rainy') {
                $weather = $this->weather->current($branch->lat, $branch->lng);
                $min = is_numeric($rule['min_mm'] ?? null) ? (float) $rule['min_mm'] : self::DEFAULT_MIN_MM;
                if ($weather === null || $weather->precipitationMm <= $min) {
                    continue;
                }
            }

            return (string) $rule['kind'];
        }

        return null;
    }

    /**
     * @return iterable<int, Customer>
     */
    private function audience(Branch $branch, CarbonImmutable $now, int $limit): iterable
    {
        $regulars = Order::withoutGlobalScopes()->select('customer_id')
            ->where('branch_id', $branch->id)
            ->where('status', OrderStatus::Delivered)
            ->where('delivered_at', '>=', $now->subDays(self::AUDIENCE_DAYS));
        $justOrdered = Order::withoutGlobalScopes()->select('customer_id')
            ->where('brand_id', $branch->brand_id)
            ->where('created_at', '>=', $now->subHours(12));

        return Customer::query()->with('user')
            ->whereIn('id', $regulars)
            ->whereNotIn('id', $justOrdered)
            ->orderByDesc('last_order_at')->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
