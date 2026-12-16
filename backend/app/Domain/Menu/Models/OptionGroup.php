<?php

namespace App\Domain\Menu\Models;

use App\Domain\Menu\Support\FlushesMenuCache;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A choice on a product, e.g. "Size" (choose 1) or "Extras" (up to 3).
 *
 * @property int $id
 * @property int $product_id
 * @property string $name_en
 * @property string $name_ar
 * @property int $min_select
 * @property int $max_select
 * @property int $sort
 * @property-read Product $product
 */
class OptionGroup extends Model
{
    use FlushesMenuCache;
    use HasLocalizedFields;

    protected $fillable = ['product_id', 'name_en', 'name_ar', 'min_select', 'max_select', 'sort'];

    public function menuBrandId(): ?int
    {
        $brandId = Product::withoutGlobalScopes()->whereKey($this->product_id)->value('brand_id');

        return $brandId === null ? null : (int) $brandId;
    }

    protected function casts(): array
    {
        return ['min_select' => 'integer', 'max_select' => 'integer', 'sort' => 'integer'];
    }

    public function isRequired(): bool
    {
        return $this->min_select > 0;
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<Option, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(Option::class)->orderBy('sort');
    }
}
