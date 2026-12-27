<?php

namespace App\Domain\Orders\Models;

use App\Domain\Shared\Concerns\HasLocalizedFields;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_id
 * @property int|null $product_id
 * @property string $name_en
 * @property string $name_ar
 * @property int $unit_price
 * @property int $options_total per unit
 * @property int $quantity
 * @property int $line_total
 * @property int $prep_minutes
 * @property string|null $notes
 * @property-read Collection<int, OrderItemOption> $options
 */
class OrderItem extends Model
{
    use HasLocalizedFields;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'unit_price' => 'integer',
            'options_total' => 'integer',
            'quantity' => 'integer',
            'line_total' => 'integer',
            'prep_minutes' => 'integer',
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<OrderItemOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(OrderItemOption::class)->orderBy('id');
    }
}
