<?php

namespace App\Domain\Menu\Models;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Builder\BuilderScene;
use App\Domain\Menu\Builder\OrderStyle;
use App\Domain\Menu\Support\FlushesMenuCache;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $brand_id
 * @property int|null $branch_id its category's: set on a branch's own menu
 * @property list<string>|null $channels order types it is offered for; null = all
 * @property int $category_id
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $description_en
 * @property string|null $description_ar
 * @property string|null $image_path
 * @property int $base_price minor units
 * @property int $prep_minutes
 * @property int|null $calories
 * @property bool $is_featured
 * @property int $sort
 * @property bool $is_active
 * @property OrderStyle $order_style
 * @property BuilderScene|null $builder_scene
 * @property-read Category $category
 * @property-read Brand $brand
 */
class Product extends Model implements TenantOwned
{
    use BelongsToTenant;
    use FlushesMenuCache;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use HasLocalizedFields;

    protected $attributes = ['order_style' => 'standard'];

    protected $fillable = [
        'brand_id', 'category_id', 'name_en', 'name_ar', 'description_en', 'description_ar',
        'image_path', 'base_price', 'prep_minutes', 'calories', 'is_featured', 'sort', 'is_active', 'channels',
        'order_style', 'builder_scene',
    ];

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
        return [
            'base_price' => 'integer',
            'prep_minutes' => 'integer',
            'calories' => 'integer',
            'is_featured' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
            'channels' => 'array',
            'order_style' => OrderStyle::class,
            'builder_scene' => BuilderScene::class,
        ];
    }

    protected static function booted(): void
    {
        // A product always belongs to its category's brand and menu.
        static::saving(function (Product $product): void {
            if ($product->isDirty('category_id') || ! $product->brand_id) {
                $category = Category::withoutGlobalScopes()->whereKey($product->category_id)->first(['brand_id', 'branch_id']);
                $product->brand_id = (int) $category?->brand_id;
                $product->branch_id = $category?->branch_id;
            }
            if ($product->channels === []) {
                $product->channels = null;
            }
        });
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<OptionGroup, $this> */
    public function optionGroups(): HasMany
    {
        return $this->hasMany(OptionGroup::class)->orderBy('sort');
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
