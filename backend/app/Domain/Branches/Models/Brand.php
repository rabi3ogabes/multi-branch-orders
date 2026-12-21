<?php

namespace App\Domain\Branches\Models;

use App\Domain\Branches\Enums\HeroMotion;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantOwned;
use App\Models\User;
use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A restaurant brand (its own name, logo, colours and menu).
 *
 * @property int $id
 * @property int $company_id
 * @property string $slug
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $tagline_en
 * @property string|null $tagline_ar
 * @property string|null $logo_path
 * @property string|null $cover_path
 * @property array{primary?: string, secondary?: string}|null $colors
 * @property HeroMotion|null $hero_motion The storefront's motion piece; null picks one from the name
 * @property bool $is_active
 * @property int $sort
 * @property-read Company $company
 */
class Brand extends Model implements TenantOwned
{
    use BelongsToTenant;

    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    use HasLocalizedFields;

    protected $fillable = [
        'company_id', 'slug', 'name_en', 'name_ar', 'tagline_en', 'tagline_ar',
        'logo_path', 'cover_path', 'colors', 'hero_motion', 'is_active', 'sort',
    ];

    public static function tenantKey(): array
    {
        return ['id', 'brand'];
    }

    protected function casts(): array
    {
        return [
            'colors' => 'array',
            'hero_motion' => HeroMotion::class,
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // New or removed brands/branches change who sees what.
        $forget = static fn () => app(TenantContext::class)->forget();
        static::created($forget);
        static::deleted($forget);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<Category, $this> */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    protected static function newFactory(): BrandFactory
    {
        return BrandFactory::new();
    }
}
