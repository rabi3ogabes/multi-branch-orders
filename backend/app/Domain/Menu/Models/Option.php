<?php

namespace App\Domain\Menu\Models;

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
 * @property-read OptionGroup $group
 */
class Option extends Model
{
    use FlushesMenuCache;
    use HasLocalizedFields;

    protected $fillable = ['option_group_id', 'name_en', 'name_ar', 'price_delta', 'is_default', 'sort', 'is_active'];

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
        ];
    }

    /** @return BelongsTo<OptionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'option_group_id');
    }
}
