<?php

namespace App\Domain\Loyalty\Stamps;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Loyalty\Rewards\Rewards;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Stamp cards: a delivered order leaves a stamp on every active card it
 * qualifies for (the card's brand, or any brand, and at least the card's
 * minimum order). The stamp that fills a card turns it into a personal
 * single-use voucher, and the next stamp starts a fresh card.
 *
 * Progress is counted, never stored: stamps on the card minus the stamps
 * already turned into rewards. A stamp is unique per order and card, so a
 * status event delivered twice stamps once. A refund takes its stamp back
 * (a voucher already given stays the customer's).
 */
final class StampCards
{
    /**
     * Active cards of a company, the admin's order first.
     *
     * @return Collection<int, StampCard>
     */
    public function active(int $companyId): Collection
    {
        return StampCard::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->with(['brand:id,name_en,name_ar,slug,logo_path,colors', 'product:id,brand_id,name_en,name_ar,base_price'])
            ->orderBy('sort')->orderBy('id')
            ->get();
    }

    /** Stamps on the customer's current (unfilled) card. */
    public function progress(StampCard $card, int $customerId): int
    {
        $stamps = Stamp::query()->where('stamp_card_id', $card->id)->where('customer_id', $customerId)->count();
        $rewarded = $this->filled($card, $customerId);

        return max(0, $stamps - $rewarded * $card->stamps_required);
    }

    /** How many times the customer filled this card. */
    public function filled(StampCard $card, int $customerId): int
    {
        return StampReward::query()->where('stamp_card_id', $card->id)->where('customer_id', $customerId)->count();
    }

    /** Whether [$order] earns a stamp on [$card]. */
    public static function qualifies(StampCard $card, Order $order): bool
    {
        return $card->is_active
            && $card->company_id === $order->company_id
            && ($card->brand_id === null || $card->brand_id === $order->brand_id)
            && $order->subtotal >= $card->min_subtotal
            && ($card->kind !== RewardKind::FreeItem || $card->product_id !== null);
    }

    /**
     * Stamps a delivered order on every card it qualifies for. Returns the
     * rewards it filled (usually none).
     *
     * @return list<StampReward>
     */
    public function stamp(Order $order): array
    {
        if (! LoyaltySettings::for(new SettingScope($order->company_id))->enabled) {
            return [];
        }

        $rewards = [];
        foreach ($this->active($order->company_id) as $card) {
            if (! self::qualifies($card, $order)) {
                continue;
            }
            $reward = DB::transaction(function () use ($card, $order): ?StampReward {
                // One writer per card at a time keeps "fills at exactly N" exact.
                /** @var StampCard $locked */
                $locked = StampCard::query()->lockForUpdate()->findOrFail($card->id);
                $added = Stamp::query()->insertOrIgnore([
                    'stamp_card_id' => $locked->id,
                    'customer_id' => $order->customer_id,
                    'order_id' => $order->id,
                    'created_at' => CarbonImmutable::now(),
                ]);
                if ($added === 0 || $this->progress($locked, $order->customer_id) < $locked->stamps_required) {
                    return null;
                }

                return $this->reward($locked->setRelation('product', $card->product), $order->customer_id);
            });
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }

        return $rewards;
    }

    /** A refunded order gives its stamps back. */
    public function unstamp(Order $order): void
    {
        Stamp::query()->where('order_id', $order->id)->delete();
    }

    /**
     * The customer's codes from filled cards, newest first.
     *
     * @return Collection<int, StampReward>
     */
    public function rewards(Customer $customer, int $limit = 30): Collection
    {
        return StampReward::query()
            ->where('customer_id', $customer->id)
            ->with(['card', 'coupon'])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    private function reward(StampCard $card, int $customerId): StampReward
    {
        $now = CarbonImmutable::now();
        $coupon = Coupon::query()->create([
            'company_id' => $card->company_id,
            'brand_id' => $card->kind === RewardKind::FreeItem ? $card->product?->brand_id : $card->brand_id,
            'customer_id' => $customerId,
            'code' => Coupon::newCode('STAMP'),
            ...Rewards::voucherFor($card->kind, $card->value, $card->max_discount, $card->product),
            'min_subtotal' => 0,
            'max_uses' => 1,
            'max_uses_per_customer' => 1,
            'reason' => 'stamp_card',
            'expires_at' => $now->addDays(max(1, $card->valid_days))->endOfDay(),
        ]);

        return StampReward::query()->create([
            'stamp_card_id' => $card->id,
            'customer_id' => $customerId,
            'coupon_id' => $coupon->id,
            'created_at' => $now,
        ])->setRelation('card', $card)->setRelation('coupon', $coupon->refresh());
    }
}
