<?php

namespace App\Domain\Customers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A car the customer drives through in. Past orders keep their own snapshot,
 * so deleting one is safe.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $plate
 * @property string $color
 * @property string|null $make
 * @property bool $is_default
 * @property-read Customer $customer
 */
class Vehicle extends Model
{
    /** Enough for a family's cars; keeps the picker short. */
    public const MAX_PER_CUSTOMER = 10;

    protected $table = 'customer_vehicles';

    protected $fillable = ['customer_id', 'plate', 'color', 'make', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * What the window needs to spot the car, frozen onto the order.
     *
     * @return array{plate: string, color: string, make: string|null}
     */
    public function snapshot(): array
    {
        return self::clean(['plate' => $this->plate, 'color' => $this->color, 'make' => $this->make]);
    }

    /**
     * Plates in capitals without stray spaces; names trimmed.
     *
     * @param  array<string, mixed>  $car
     * @return array{plate: string, color: string, make: string|null}
     */
    public static function clean(array $car): array
    {
        $make = trim((string) ($car['make'] ?? ''));

        return [
            'plate' => mb_strtoupper((string) preg_replace('/\s+/u', ' ', trim((string) ($car['plate'] ?? '')))),
            'color' => trim((string) ($car['color'] ?? '')),
            'make' => $make === '' ? null : $make,
        ];
    }
}
