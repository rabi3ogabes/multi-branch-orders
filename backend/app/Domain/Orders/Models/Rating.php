<?php

namespace App\Domain\Orders\Models;

use App\Domain\Customers\Models\Customer;
use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The customer's verdict on one order: the food, and the delivery when a
 * driver brought it. Written once, by Ratings.
 *
 * @property int $id
 * @property int $order_id
 * @property int $customer_id
 * @property int $company_id
 * @property int $branch_id
 * @property int|null $driver_id drivers.id
 * @property int $food_stars 1–5
 * @property int|null $delivery_stars 1–5
 * @property list<string>|null $tags
 * @property string|null $comment
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Order $order
 * @property-read Customer $customer
 * @property-read Driver|null $driver
 */
class Rating extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'food_stars' => 'integer',
            'delivery_stars' => 'integer',
            'tags' => 'array',
            'comment' => 'encrypted',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return array{food_stars: int, delivery_stars: int|null, tags: list<string>, comment: string|null}
     */
    public function present(): array
    {
        return [
            'food_stars' => $this->food_stars,
            'delivery_stars' => $this->delivery_stars,
            'tags' => $this->tags ?? [],
            'comment' => $this->comment,
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
