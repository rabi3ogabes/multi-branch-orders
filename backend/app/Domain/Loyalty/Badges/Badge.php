<?php

namespace App\Domain\Loyalty\Badges;

use App\Domain\Branches\Models\Brand;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A badge: its rule and threshold, an icon, an optional brand and bonus
 * points given once when it is earned.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property BadgeRule $rule
 * @property int $threshold
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $description_en
 * @property string|null $description_ar
 * @property string $icon
 * @property int $bonus_points
 * @property bool $is_active
 * @property int $sort
 * @property-read Brand|null $brand
 */
class Badge extends Model
{
    use HasLocalizedFields;

    /** The icons HQ can pick (the apps draw them). */
    public const ICONS = [
        'emoji_events', 'workspace_premium', 'military_tech', 'star', 'favorite', 'local_fire_department',
        'explore', 'nightlight', 'restaurant', 'lunch_dining', 'local_pizza', 'ramen_dining', 'group_add', 'diamond',
    ];

    protected $table = 'loyalty_badges';

    protected $fillable = [
        'company_id', 'brand_id', 'rule', 'threshold', 'name_en', 'name_ar', 'description_en', 'description_ar',
        'icon', 'bonus_points', 'is_active', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'rule' => BadgeRule::class,
            'threshold' => 'integer',
            'bonus_points' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withoutGlobalScopes();
    }

    /** @return HasMany<CustomerBadge, $this> */
    public function earners(): HasMany
    {
        return $this->hasMany(CustomerBadge::class, 'badge_id');
    }
}
