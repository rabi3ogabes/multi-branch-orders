<?php

namespace App\Domain\Drivers\Models;

use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\EarningType;
use App\Domain\Orders\Models\Order;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One part of a driver's pay (base, distance, per extra order, peak bonus)
 * or an HQ adjustment. Written when a trip completes.
 *
 * @property int $id
 * @property int $driver_id
 * @property int $company_id
 * @property int|null $shift_id
 * @property int|null $trip_id
 * @property int|null $order_id
 * @property EarningType $type
 * @property int $amount minor units
 * @property CarbonImmutable $earned_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Driver $driver
 * @property-read Trip|null $trip
 */
class DriverEarning extends Model implements TenantOwned
{
    use BelongsToTenant;

    protected $fillable = ['driver_id', 'company_id', 'shift_id', 'trip_id', 'order_id', 'type', 'amount', 'earned_at'];

    public static function tenantKey(): array
    {
        return ['company_id', 'company'];
    }

    protected function casts(): array
    {
        return [
            'type' => EarningType::class,
            'amount' => 'integer',
            'earned_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<Trip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
