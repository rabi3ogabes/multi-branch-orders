<?php

namespace App\Domain\Loyalty;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\Tier;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Loyalty tiers.
 *
 * Qualifying points = the points the customer's delivered spend of the last
 * 12 months earns at the company's base rate (refunded orders drop out;
 * tier multipliers and bonuses don't count, so a tier never feeds itself).
 * The tier is the highest whose threshold those points reach; it is worked
 * out again on every delivery and nightly (so it can also go down).
 *
 * Perks per tier: a points multiplier (on orders and the birthday gift) and
 * free deliveries each calendar month (applied automatically at checkout).
 */
final class LoyaltyTiers
{
    public const WINDOW_MONTHS = 12;

    public function qualifyingPoints(Customer $customer, LoyaltySettings $settings, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $spend = (int) Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('status', OrderStatus::Delivered)
            ->where('delivered_at', '>', $now->subMonthsNoOverflow(self::WINDOW_MONTHS))
            ->sum('subtotal');

        return $settings->pointsFor($spend);
    }

    /** Work the tier out again and store it (only the tier columns are written). */
    public function recompute(Customer $customer, ?CarbonImmutable $now = null): Tier
    {
        $now ??= CarbonImmutable::now();
        $settings = LoyaltySettings::forCompany($customer->homeCompanyId());
        $points = $this->qualifyingPoints($customer, $settings, $now);
        $tier = $settings->tierFor($points);

        Customer::query()->whereKey($customer->id)->update([
            'tier' => $tier->value,
            'tier_points' => $points,
            'tier_updated_at' => $now,
        ]);
        $customer->forceFill(['tier' => $tier->value, 'tier_points' => $points, 'tier_updated_at' => $now])->syncOriginalAttributes(['tier', 'tier_points', 'tier_updated_at']);

        return $tier;
    }

    /**
     * Nightly: everyone who delivered within the window (plus a day, so the
     * ones dropping out are seen) or still holds a tier above bronze.
     *
     * @return int customers whose tier changed
     */
    public function recomputeAll(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $since = $now->subMonthsNoOverflow(self::WINDOW_MONTHS)->subDays(2);
        $changed = 0;

        Customer::query()
            ->where(fn ($q) => $q->where('tier', '!=', Tier::Bronze->value)
                ->orWhere('tier_points', '>', 0)
                ->orWhereIn('id', Order::withoutGlobalScopes()->select('customer_id')
                    ->where('status', OrderStatus::Delivered)->where('delivered_at', '>', $since)))
            ->chunkById(500, function ($customers) use ($now, &$changed) {
                foreach ($customers as $customer) {
                    /** @var Customer $customer */
                    $before = $customer->tier;
                    if ($this->recompute($customer, $now)->value !== $before) {
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    /**
     * Free deliveries the tier still gives this calendar month (UTC month of
     * the order; cancelled and rejected orders give theirs back).
     */
    public function freeDeliveriesLeft(Customer $customer, LoyaltySettings $settings, ?CarbonImmutable $now = null): int
    {
        $allowance = $settings->freeDeliveriesFor(Tier::of($customer->tier));
        if ($allowance <= 0) {
            return 0;
        }

        $now ??= CarbonImmutable::now();
        $used = Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('free_delivery_perk', true)
            ->where('created_at', '>=', $now->startOfMonth())
            ->whereNotIn('status', [OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch])
            ->count();

        return max(0, $allowance - $used);
    }

    /**
     * The wallet's tier block (GET /me/loyalty).
     *
     * `progress` (0–1) is how far the qualifying points have come from this
     * tier's threshold toward the next one's.
     *
     * @return array{key: string, name: string, multiplier: float, min_points: int, points: int, perks: list<string>, next: array{key: string, name: string, min_points: int, points_needed: int, progress: float}|null}
     */
    public function present(Customer $customer, LoyaltySettings $settings, ?string $locale = null): array
    {
        $tier = Tier::of($customer->tier);
        $next = $tier->next();
        $from = $settings->thresholdFor($tier);

        return [
            'key' => $tier->value,
            'name' => $tier->label($locale),
            'multiplier' => round($settings->multiplierFor($tier) / 100, 2),
            'min_points' => $from,
            'points' => $customer->tier_points,
            'perks' => $this->perks($tier, $settings, $locale),
            'next' => $next === null ? null : [
                'key' => $next->value,
                'name' => $next->label($locale),
                'min_points' => $settings->thresholdFor($next),
                'points_needed' => max(0, $settings->thresholdFor($next) - $customer->tier_points),
                'progress' => round(min(1, max(0, ($customer->tier_points - $from) / max(1, $settings->thresholdFor($next) - $from))), 3),
            ],
        ];
    }

    /** @return list<string> */
    public function perks(Tier $tier, LoyaltySettings $settings, ?string $locale = null): array
    {
        $multiplier = $settings->multiplierFor($tier);
        $times = rtrim(rtrim(number_format($multiplier / 100, 2, '.', ''), '0'), '.');
        $free = $settings->freeDeliveriesFor($tier);

        $perks = [$multiplier > 100
            ? __('loyalty.perks.multiplier', ['times' => $times], $locale)
            : __('loyalty.perks.points', [], $locale)];
        if ($free > 0) {
            $perks[] = trans_choice('loyalty.perks.free_deliveries', $free, ['count' => $free], $locale);
        }
        $perks[] = $multiplier > 100
            ? __('loyalty.perks.birthday_multiplier', ['times' => $times], $locale)
            : __('loyalty.perks.birthday', [], $locale);

        return $perks;
    }
}
