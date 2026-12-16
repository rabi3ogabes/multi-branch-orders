<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Orders\Enums\CouponType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A discount code: a public campaign code, or a personal voucher (apology,
 * birthday, referral) when `customer_id` is set.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $customer_id
 * @property string $code
 * @property CouponType $type
 * @property int $value percent points, or minor units
 * @property int|null $max_discount
 * @property int $min_subtotal
 * @property int|null $max_uses
 * @property int $max_uses_per_customer
 * @property int $uses
 * @property string $reason
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $expires_at
 * @property bool $is_active
 */
class Coupon extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'max_discount' => 'integer',
            'min_subtotal' => 'integer',
            'max_uses' => 'integer',
            'max_uses_per_customer' => 'integer',
            'uses' => 'integer',
            'starts_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function newCode(string $prefix): string
    {
        do {
            $code = $prefix.'-'.Str::of(Str::random(24))->upper()->replaceMatches('/[^A-HJ-NP-Z2-9]/', '')->substr(0, 6)->value();
        } while (strlen($code) < strlen($prefix) + 7 || self::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * The discount this coupon gives on a subtotal, never more than the subtotal.
     */
    public function discountFor(int $subtotal): int
    {
        $amount = $this->type === CouponType::Percent
            ? intdiv($subtotal * $this->value, 100)
            : $this->value;

        if ($this->max_discount !== null) {
            $amount = min($amount, $this->max_discount);
        }

        return max(0, min($amount, $subtotal));
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }
}
