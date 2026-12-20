<?php

namespace App\Domain\Menu\Models;

use App\Domain\Menu\Builder\LayerArt;
use App\Domain\Menu\Support\FlushesMenuCache;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $option_group_id
 * @property string $name_en
 * @property string $name_ar
 * @property int $price_delta minor units, may be negative
 * @property bool $is_default
 * @property int $sort
 * @property bool $is_active
 * @property string|null $layer_path what it adds to a built dish (public disk)
 * @property float|null $layer_aspect its height ÷ width
 * @property string|null $layer_top_path a stacked dish's top half (a bun's crown)
 * @property float|null $layer_top_aspect
 * @property-read OptionGroup $group
 */
class Option extends Model
{
    use FlushesMenuCache;
    use HasLocalizedFields;

    protected $fillable = [
        'option_group_id', 'name_en', 'name_ar', 'price_delta', 'is_default', 'sort', 'is_active',
        'layer_path', 'layer_top_path',
    ];

    public function menuBrandId(): ?int
    {
        $brandId = DB::table('option_groups')
            ->join('products', 'products.id', '=', 'option_groups.product_id')
            ->where('option_groups.id', $this->option_group_id)
            ->value('products.brand_id');

        return $brandId === null ? null : (int) $brandId;
    }

    protected function casts(): array
    {
        return [
            'price_delta' => 'integer',
            'is_default' => 'boolean',
            'sort' => 'integer',
            'is_active' => 'boolean',
            'layer_aspect' => 'float',
            'layer_top_aspect' => 'float',
        ];
    }

    protected static function booted(): void
    {
        // Measured once, so the app can lay a built dish out before its pictures load.
        static::saving(function (Option $option): void {
            if ($option->isDirty('layer_path') || ($option->layer_path !== null && $option->layer_aspect === null)) {
                $option->layer_aspect = LayerArt::aspect($option->layer_path);
            }
            if ($option->isDirty('layer_top_path') || ($option->layer_top_path !== null && $option->layer_top_aspect === null)) {
                $option->layer_top_aspect = LayerArt::aspect($option->layer_top_path);
            }
        });
    }

    /** @return BelongsTo<OptionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'option_group_id');
    }
}
