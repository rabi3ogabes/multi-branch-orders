<?php

namespace App\Domain\Loyalty\Stamps;

use App\Domain\Branches\Models\Brand;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Menu\Models\Product;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stamp card: how many qualifying deliveries fill it (from one brand, or
 * any), the smallest order that earns a stamp, and the prize a full card
 * gives (an amount or percent off, free delivery, a free dish).
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $product_id
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $description_en
 * @property string|null $description_ar
 * @property int $stamps_required
 * @property int $min_subtotal minor units
 * @property RewardKind $kind
 * @property int $value percent for Percent, minor units for Amount
 * @property int|null $max_discount minor units
 * @property int $valid_days
 * @property bool $is_active
 * @property int $sort
 * @property-read Brand|null $brand
 * @property-read Product|null $product
 */
class StampCard extends Model
{
    use HasLocalizedFields;

    protected $table = 'loyalty_stamp_cards';

    protected $fillable = [
        'company_id', 'brand_id', 'product_id', 'name_en', 'name_ar', 'description_en', 'description_ar',
        'stamps_required', 'min_subtotal', 'kind', 'value', 'max_discount', 'valid_days', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'kind' => RewardKind::class,
            'stamps_required' => 'integer',
            'min_subtotal' => 'integer',
            'value' => 'integer',
            'max_discount' => 'integer',
            'valid_days' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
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

    /** @return HasMany<Stamp, $this> */
    public function stamps(): HasMany
    {
        return $this->hasMany(Stamp::class, 'stamp_card_id');
    }

    /** @return HasMany<StampReward, $this> */
    public function rewards(): HasMany
    {
        return $this->hasMany(StampReward::class, 'stamp_card_id');
    }
}
