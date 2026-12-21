<?php

namespace App\Domain\Customers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A saved delivery address. Deleting one hides it; past orders keep their
 * own snapshot of where they went.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $label
 * @property float $lat
 * @property float $lng
 * @property string|null $zone
 * @property string|null $street
 * @property string|null $building
 * @property string|null $floor
 * @property string|null $apartment
 * @property string|null $directions
 * @property string|null $phone
 * @property string|null $car_plate
 * @property bool $is_default
 * @property-read Customer $customer
 */
class Address extends Model
{
    use SoftDeletes;

    protected $fillable = ['customer_id', 'label', 'lat', 'lng', 'zone', 'street', 'building', 'floor', 'apartment', 'directions', 'phone', 'car_plate', 'is_default'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'is_default' => 'boolean',
            // Encrypted at rest: never searched by value.
            'street' => 'encrypted',
            'directions' => 'encrypted',
            'phone' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * What the driver needs, frozen onto the order.
     *
     * @return array{label: string, zone: string|null, street: string|null, building: string|null, floor: string|null, apartment: string|null, directions: string|null, phone: string|null, car_plate: string|null}
     */
    public function snapshot(): array
    {
        return [
            'label' => $this->label,
            'zone' => $this->zone,
            'street' => $this->street,
            'building' => $this->building,
            'floor' => $this->floor,
            'apartment' => $this->apartment,
            'directions' => $this->directions,
            'phone' => $this->phone,
            'car_plate' => $this->car_plate,
        ];
    }
}
