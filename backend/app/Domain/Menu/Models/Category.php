<?php

namespace App\Domain\Menu\Models;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Support\FlushesMenuCache;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $brand_id
 * @property int|null $branch_id set on a branch's own menu; null on the brand's shared menu
 * @property string $name_en
 * @property string $name_ar
 * @property int $sort
 * @property bool $is_active
 * @property-read Brand $brand
 */
class Category extends Model implements TenantOwned
{
    use BelongsToTenant;
    use FlushesMenuCache;

    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    use HasLocalizedFields;

    protected $fillable = ['brand_id', 'branch_id', 'name_en', 'name_ar', 'sort', 'is_active'];

    public static function tenantKey(): array
    {
        return ['brand_id', 'brand'];
    }

    public function menuBrandId(): ?int
    {
        return $this->brand_id;
    }

    protected function casts(): array
    {
        return ['sort' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    protected static function newFactory(): CategoryFactory
    {
        return CategoryFactory::new();
    }
}
