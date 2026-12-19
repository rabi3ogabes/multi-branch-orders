<?php

namespace App\Domain\Loyalty\Rewards;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Shared\Settings\SettingScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The rewards wallet: the rewards a customer can swap points for, the swap
 * itself, and the codes they hold.
 *
 * A swap takes the points (a reward_claim ledger row, on the locked
 * customer row) and makes a personal single-use voucher in one
 * transaction. Checkout applies the code like any voucher, and a cancelled
 * order gives it back, so a reward is never lost to a cancellation. A code
 * that expires unused does not refund its points.
 */
final class Rewards
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    /**
     * Active rewards of the customer's company, cheapest first within the
     * admin's order, skipping those sold out.
     *
     * @return Collection<int, LoyaltyReward>
     */
    public function catalog(int $companyId): Collection
    {
        return LoyaltyReward::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('stock')->orWhereColumn('claimed', '<', 'stock'))
            ->with(['brand:id,name_en,name_ar', 'product:id,name_en,name_ar,base_price'])
            ->orderBy('sort')->orderBy('points')
            ->get();
    }

    /**
     * The customer's codes from rewards, newest first.
     *
     * @return Collection<int, RewardClaim>
     */
    public function claims(Customer $customer, int $limit = 30): Collection
    {
        return RewardClaim::query()
            ->where('customer_id', $customer->id)
            ->with(['reward', 'coupon'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /** How many times this customer swapped points for this reward. */
    public function claimedBy(LoyaltyReward $reward, Customer $customer): int
    {
        return RewardClaim::query()->where('reward_id', $reward->id)->where('customer_id', $customer->id)->count();
    }

    /**
     * Swap points for a reward: the points go, a personal code comes.
     *
     * @throws ValidationException (field `reward`) when it is off, sold out,
     *                             claimed to its limit, or the points fall short
     */
    public function claim(Customer $customer, LoyaltyReward $reward): RewardClaim
    {
        $settings = LoyaltySettings::for(new SettingScope($reward->company_id));
        if (! $settings->enabled) {
            throw self::fail('off');
        }

        return DB::transaction(function () use ($customer, $reward) {
            /** @var LoyaltyReward $locked */
            $locked = LoyaltyReward::query()->lockForUpdate()->findOrFail($reward->id);
            if (! $locked->is_active || ($locked->kind === RewardKind::FreeItem && $locked->product === null)) {
                throw self::fail('unavailable');
            }
            if ($locked->left() === 0) {
                throw self::fail('sold_out');
            }

            $holder = $this->loyalty->lock($customer);
            if ($locked->per_customer !== null && $this->claimedBy($locked, $holder) >= $locked->per_customer) {
                throw self::fail('limit');
            }
            if ($holder->points < $locked->points) {
                throw self::fail('points', ['points' => number_format($locked->points)]);
            }

            $now = CarbonImmutable::now();
            $coupon = Coupon::query()->create([
                'company_id' => $locked->company_id,
                'brand_id' => $locked->kind === RewardKind::FreeItem ? $locked->product->brand_id : $locked->brand_id,
                'customer_id' => $holder->id,
                'code' => Coupon::newCode('REWARD'),
                ...self::voucher($locked),
                'min_subtotal' => $locked->min_subtotal,
                'max_uses' => 1,
                'max_uses_per_customer' => 1,
                'reason' => 'reward',
                'expires_at' => $now->addDays(max(1, $locked->valid_days))->endOfDay(),
            ]);

            $this->loyalty->append($holder, $locked->company_id, null, LedgerType::RewardClaim, -$locked->points, 'reward:'.$locked->id);
            $customer->setRawAttributes($holder->getAttributes(), true);
            $locked->increment('claimed');

            return RewardClaim::query()->create([
                'reward_id' => $locked->id,
                'customer_id' => $holder->id,
                'coupon_id' => $coupon->id,
                'points' => $locked->points,
                'created_at' => $now,
            ])->setRelation('reward', $locked)->setRelation('coupon', $coupon->refresh());
        });
    }

    /**
     * The voucher columns a reward makes. A free dish is 100% off that one
     * product, capped at its base price (one portion, options not included).
     *
     * @return array{type: CouponType, value: int, max_discount: int|null, product_ids?: list<int>}
     */
    public static function voucher(LoyaltyReward $reward): array
    {
        return self::voucherFor($reward->kind, $reward->value, $reward->max_discount, $reward->product);
    }

    /**
     * The voucher columns for a prize of [$kind] (rewards and stamp cards).
     *
     * @return array{type: CouponType, value: int, max_discount: int|null, product_ids?: list<int>}
     */
    public static function voucherFor(RewardKind $kind, int $value, ?int $maxDiscount, ?Product $product): array
    {
        return match ($kind) {
            RewardKind::Amount => ['type' => CouponType::Fixed, 'value' => $value, 'max_discount' => null],
            RewardKind::Percent => ['type' => CouponType::Percent, 'value' => min(100, $value), 'max_discount' => $maxDiscount],
            RewardKind::FreeDelivery => ['type' => CouponType::FreeDelivery, 'value' => 0, 'max_discount' => $maxDiscount],
            RewardKind::FreeItem => [
                'type' => CouponType::Percent,
                'value' => 100,
                'max_discount' => (int) $product?->base_price,
                'product_ids' => [(int) $product?->id],
            ],
        };
    }

    /**
     * Where a held code stands: ready to use, used on an order, or expired.
     *
     * @return 'available'|'used'|'expired'
     */
    public static function status(Coupon $coupon, ?CarbonImmutable $now = null): string
    {
        if ($coupon->uses >= ($coupon->max_uses ?? 1)) {
            return 'used';
        }

        return $coupon->expires_at !== null && $coupon->expires_at->lessThanOrEqualTo($now ?? CarbonImmutable::now()) ? 'expired' : 'available';
    }

    /** @param  array<string, string>  $replace */
    private static function fail(string $key, array $replace = []): ValidationException
    {
        return ValidationException::withMessages(['reward' => __('loyalty.rewards.errors.'.$key, $replace)]);
    }
}
