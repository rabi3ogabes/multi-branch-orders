<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Pricing\PricedLine;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A discount code: a public campaign code, or a personal voucher (apology,
 * birthday, win-back, flash offer…) when `customer_id` is set.
 *
 * Scope: company always; optionally one brand, one branch, and a set of
 * products and/or categories (the "qualifying lines"). See CouponType for
 * what each type takes off.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $branch_id
 * @property int|null $customer_id
 * @property string $code
 * @property CouponType $type
 * @property int $value percent points, or minor units (unused for free_delivery and bogo)
 * @property int|null $max_discount
 * @property int $min_subtotal
 * @property int|null $max_uses
 * @property int $max_uses_per_customer
 * @property bool $first_order_only
 * @property list<int>|null $product_ids
 * @property list<int>|null $category_ids
 * @property int $uses
 * @property string $reason
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $expires_at
 * @property bool $is_active
 * @property bool $is_featured shown on the store's home as an offer
 * @property string|null $headline_en
 * @property string|null $headline_ar
 * @property CarbonImmutable|null $created_at
 * @property-read Brand|null $brand
 * @property-read Branch|null $branch
 * @property-read Customer|null $customer
 */
class Coupon extends Model
{
    use HasLocalizedFields;

    protected $guarded = ['id'];

    protected $attributes = [
        'first_order_only' => false,
        'is_featured' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'max_discount' => 'integer',
            'min_subtotal' => 'integer',
            'max_uses' => 'integer',
            'max_uses_per_customer' => 'integer',
            'first_order_only' => 'boolean',
            'product_ids' => 'array',
            'category_ids' => 'array',
            'uses' => 'integer',
            'starts_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * A readable unique code: PREFIX-XXXXXX, without 0/O/1/I.
     */
    public static function newCode(string $prefix): string
    {
        $prefix = Str::of($prefix)->upper()->replaceMatches('/[^A-Z0-9]/', '')->substr(0, 10)->value() ?: 'GIFT';

        do {
            $code = $prefix.'-'.Str::of(Str::random(24))->upper()->replaceMatches('/[^A-HJ-NP-Z2-9]/', '')->substr(0, 6)->value();
        } while (strlen($code) < strlen($prefix) + 7 || self::query()->where('code', $code)->exists());

        return $code;
    }

    /**
     * The discount on a plain subtotal (percent and fixed; the other types
     * need the cart and are worked out by discountForLines()).
     */
    public function discountFor(int $subtotal): int
    {
        $amount = match ($this->type) {
            CouponType::Percent => intdiv($subtotal * $this->value, 100),
            CouponType::Fixed => $this->value,
            CouponType::FreeDelivery, CouponType::Bogo => 0,
        };

        return $this->capped($amount, $subtotal);
    }

    /**
     * The discount on the cart lines (free delivery takes nothing off the
     * food; see Coupons::apply for the fee).
     *
     * @param  list<PricedLine>  $lines
     */
    public function discountForLines(array $lines): int
    {
        $qualifying = $this->qualifyingLines($lines);
        $base = array_sum(array_map(fn (PricedLine $l) => $l->lineTotal(), $qualifying));

        $unitPrices = array_map(fn (PricedLine $l) => $l->unitPrice + $l->optionsTotal, $qualifying);

        $amount = match ($this->type) {
            CouponType::Percent => intdiv($base * $this->value, 100),
            CouponType::Fixed => $this->value,
            CouponType::Bogo => $unitPrices !== [] && self::units($qualifying) >= 2 ? min($unitPrices) : 0,
            CouponType::FreeDelivery => 0,
        };

        return $this->capped($amount, $base);
    }

    /**
     * The lines inside the coupon's product/category scope (all lines when it
     * has none).
     *
     * @param  list<PricedLine>  $lines
     * @return list<PricedLine>
     */
    public function qualifyingLines(array $lines): array
    {
        $products = array_map('intval', $this->product_ids ?? []);
        $categories = array_map('intval', $this->category_ids ?? []);
        if ($products === [] && $categories === []) {
            return $lines;
        }

        return array_values(array_filter($lines, fn (PricedLine $l) => in_array($l->line->product->id, $products, true)
            || in_array($l->line->product->category_id, $categories, true)));
    }

    /** @param list<PricedLine> $lines */
    public static function units(array $lines): int
    {
        return array_sum(array_map(fn (PricedLine $l) => $l->line->quantity, $lines));
    }

    public function isScopedToItems(): bool
    {
        return ($this->product_ids ?? []) !== [] || ($this->category_ids ?? []) !== [];
    }

    /**
     * The offers shown on the store (the app's home and the website): featured
     * public codes that work right now, soonest to end first.
     *
     * @return Builder<self>
     */
    public static function onStore(): Builder
    {
        $now = CarbonImmutable::now();

        return self::query()
            ->with('brand')
            ->where('is_featured', true)
            ->where('is_active', true)
            ->whereNull('customer_id')
            ->where(fn (Builder $q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'))
            ->where(fn (Builder $q) => $q->whereNull('brand_id')->orWhereHas('brand', fn (Builder $b) => $b->where('is_active', true)))
            ->orderByRaw('expires_at is null')
            ->orderBy('expires_at')
            ->orderBy('id')
            ->limit(12);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    private function capped(int $amount, int $base): int
    {
        if ($this->max_discount !== null) {
            $amount = min($amount, $this->max_discount);
        }

        return max(0, min($amount, $base));
    }
}
