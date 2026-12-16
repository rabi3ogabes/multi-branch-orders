<?php

namespace App\Domain\Orders\Models;

use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int|null $option_id
 * @property string $group_name_en
 * @property string $group_name_ar
 * @property string $name_en
 * @property string $name_ar
 * @property int $price_delta
 */
class OrderItemOption extends Model
{
    use HasLocalizedFields;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_delta' => 'integer'];
    }
}
