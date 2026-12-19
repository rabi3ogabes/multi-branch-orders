<?php

namespace App\Domain\Loyalty\Rewards;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Product;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A reward in the rewards wallet: what it gives (kind, value, product), its
 * price in points, how long the code it makes stays valid, and optional
 * limits (stock in total, claims per customer, a brand, a minimum order).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $product_id
 * @property RewardKind $kind
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $description_en
 * @property string|null $description_ar
 * @property int $points
 * @property int $value percent for Percent, minor units for Amount
 * @property int|null $max_discount minor units
 * @property int $min_subtotal minor units
 * @property int $valid_days
 * @property int|null $stock claims allowed in total; null = unlimited
 * @property int|null $per_customer claims allowed per customer; null = unlimited
 * @property int $claimed
 * @property bool $is_active
 * @property int $sort
 * @property-read Brand|null $brand
 * @property-read Product|null $product
 */
class LoyaltyReward extends Model
{
    use HasLocalizedFields;

    protected $fillable = [
        'company_id', 'brand_id', 'product_id', 'kind', 'name_en', 'name_ar', 'description_en', 'description_ar',
        'points', 'value', 'max_discount', 'min_subtotal', 'valid_days', 'stock', 'per_customer', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'kind' => RewardKind::class,
            'points' => 'integer',
            'value' => 'integer',
            'max_discount' => 'integer',
            'min_subtotal' => 'integer',
            'valid_days' => 'integer',
            'stock' => 'integer',
            'per_customer' => 'integer',
            'claimed' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** Claims left in stock; null when unlimited. */
    public function left(): ?int
    {
        return $this->stock === null ? null : max(0, $this->stock - $this->claimed);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScopes();
    }

    /** @return HasMany<RewardClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(RewardClaim::class, 'reward_id');
    }
}
