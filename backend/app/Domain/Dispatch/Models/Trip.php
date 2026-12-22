<?php

namespace App\Domain\Dispatch\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Enums\AlertReason;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Models\Order;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A delivery run from one branch. A batch is a trip with several orders,
 * visited in `orders.trip_sequence` order.
 *
 * Written by the Dispatcher and TripFlow only.
 *
 * @property int $id
 * @property int $company_id
 * @property int $branch_id
 * @property int|null $driver_id drivers.id
 * @property TripStatus $status
 * @property CarbonImmutable $dispatch_at the first moment it was due a driver
 * @property float $search_radius_km
 * @property int $misses declined and expired offers
 * @property CarbonImmutable|null $assigned_at
 * @property int|null $assigned_by users.id of the staff who picked the driver by hand; null for a taken offer
 * @property CarbonImmutable|null $arrived_branch_at
 * @property CarbonImmutable|null $picked_up_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $alerted_at
 * @property AlertReason|null $alert_reason
 * @property float|null $distance_km branch → stops, planned
 * @property int $earnings minor units
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Branch $branch
 * @property-read Company $company
 * @property-read Driver|null $driver
 * @property-read Collection<int, Order> $orders
 * @property-read Collection<int, DriverOffer> $offers
 */
class Trip extends Model implements TenantOwned
{
    use BelongsToTenant;

    protected $fillable = [
        'company_id', 'branch_id', 'driver_id', 'status', 'dispatch_at', 'search_radius_km', 'misses',
        'assigned_at', 'assigned_by', 'arrived_branch_at', 'picked_up_at', 'completed_at', 'cancelled_at',
        'alerted_at', 'alert_reason', 'distance_km', 'earnings',
    ];

    public static function tenantKey(): array
    {
        return ['branch_id', 'branch'];
    }

    protected function casts(): array
    {
        return [
            'status' => TripStatus::class,
            'dispatch_at' => 'immutable_datetime',
            'search_radius_km' => 'float',
            'misses' => 'integer',
            'assigned_at' => 'immutable_datetime',
            'arrived_branch_at' => 'immutable_datetime',
            'picked_up_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'alerted_at' => 'immutable_datetime',
            'assigned_by' => 'integer',
            'alert_reason' => AlertReason::class,
            'distance_km' => 'float',
            'earnings' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** The open offer, if any. */
    public function pendingOffer(): ?DriverOffer
    {
        return DriverOffer::query()
            ->where('trip_id', $this->id)
            ->where('status', OfferStatus::Pending)
            ->latest('id')
            ->first();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * The orders, in stop order.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->orderBy('trip_sequence')->orderBy('id');
    }

    /** @return HasMany<DriverOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(DriverOffer::class);
    }
}
