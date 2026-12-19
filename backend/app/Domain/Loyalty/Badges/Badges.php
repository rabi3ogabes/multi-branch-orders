<?php

namespace App\Domain\Loyalty\Badges;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Badges: how far a customer is towards each of a company's badges, and
 * awarding the ones a delivered order completes (once each, with their
 * bonus points). Progress is counted from delivered orders, never stored,
 * so it is always right; an earned badge is kept even if an order is
 * later refunded.
 */
final class Badges
{
    /** Late night: from this hour … */
    public const LATE_FROM = 22;

    /** … until this one (exclusive), the company's local time. */
    public const LATE_UNTIL = 4;

    public function __construct(private readonly LoyaltyService $loyalty) {}

    /**
     * A company's active badges, the admin's order first.
     *
     * @return Collection<int, Badge>
     */
    public function active(int $companyId): Collection
    {
        return Badge::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->with('brand:id,name_en,name_ar')
            ->orderBy('sort')->orderBy('id')
            ->get();
    }

    /**
     * The customer's count towards each badge, by badge id.
     *
     * @param  SupportCollection<int, Badge>  $badges
     * @return array<int, int>
     */
    public function progress(int $customerId, int $companyId, SupportCollection $badges): array
    {
        $out = [];
        $memo = [];
        foreach ($badges as $badge) {
            $key = $badge->rule->value.':'.($badge->rule->takesBrand() ? ($badge->brand_id ?? 0) : 0);
            $out[$badge->id] = $memo[$key] ??= $this->count($badge->rule, $customerId, $companyId, $badge->rule->takesBrand() ? $badge->brand_id : null);
        }

        return $out;
    }

    /**
     * Awards every badge [$order]'s delivery completes. Returns the new ones.
     *
     * @return list<CustomerBadge>
     */
    public function award(Order $order): array
    {
        $companyId = $order->company_id;
        if (! LoyaltySettings::for(new SettingScope($companyId))->enabled) {
            return [];
        }
        $earned = CustomerBadge::query()->where('customer_id', $order->customer_id)->pluck('badge_id')->all();
        $open = $this->active($companyId)->reject(fn (Badge $b) => in_array($b->id, $earned, true))->values();
        if ($open->isEmpty()) {
            return [];
        }

        $progress = $this->progress($order->customer_id, $companyId, $open);
        $new = [];
        foreach ($open as $badge) {
            if ($progress[$badge->id] < $badge->threshold) {
                continue;
            }
            $awarded = DB::transaction(function () use ($badge, $order): ?CustomerBadge {
                $added = CustomerBadge::query()->insertOrIgnore([
                    'badge_id' => $badge->id,
                    'customer_id' => $order->customer_id,
                    'order_id' => $order->id,
                    'earned_at' => CarbonImmutable::now(),
                ]);
                if ($added === 0) {
                    return null;
                }
                if ($badge->bonus_points > 0) {
                    $customer = $this->loyalty->lock(Customer::query()->findOrFail($order->customer_id));
                    $this->loyalty->append($customer, $badge->company_id, $order->id, LedgerType::BadgeBonus, $badge->bonus_points, 'badge:'.$badge->id);
                }

                return CustomerBadge::query()->where('badge_id', $badge->id)->where('customer_id', $order->customer_id)->sole()
                    ->setRelation('badge', $badge);
            });
            if ($awarded !== null) {
                $new[] = $awarded;
            }
        }

        return $new;
    }

    /** The customer's count for one rule (and brand). */
    private function count(BadgeRule $rule, int $customerId, int $companyId, ?int $brandId): int
    {
        $delivered = fn (): Builder => Order::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('status', OrderStatus::Delivered->value)
            ->when($brandId !== null, fn (Builder $q) => $q->where('brand_id', $brandId));

        return match ($rule) {
            BadgeRule::Orders => $delivered()->where('customer_id', $customerId)->count(),
            BadgeRule::BrandsTried => $delivered()->where('customer_id', $customerId)->distinct()->count('brand_id'),
            BadgeRule::Spend => (int) $delivered()->where('customer_id', $customerId)->sum('subtotal'),
            BadgeRule::LateNight => $delivered()->where('customer_id', $customerId)->pluck('created_at')
                ->filter(function (mixed $at): bool {
                    $hour = CarbonImmutable::parse($at)->setTimezone((string) config('platform.install.timezone', 'Asia/Qatar'))->hour;

                    return $hour >= self::LATE_FROM || $hour < self::LATE_UNTIL;
                })->count(),
            BadgeRule::Referrals => Customer::query()
                ->where('referred_by', $customerId)
                ->whereIn('id', $delivered()->select('customer_id'))
                ->count(),
        };
    }
}
