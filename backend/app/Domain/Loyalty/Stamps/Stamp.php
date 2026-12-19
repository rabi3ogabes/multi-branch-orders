<?php

namespace App\Domain\Loyalty\Stamps;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One stamp: a delivered order on a card. At most one per order and card.
 *
 * @property int $id
 * @property int $stamp_card_id
 * @property int $customer_id
 * @property int $order_id
 * @property CarbonImmutable|null $created_at
 */
class Stamp extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'loyalty_stamps';

    protected $fillable = ['stamp_card_id', 'customer_id', 'order_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
