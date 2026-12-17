<?php

namespace App\Domain\Drivers\Models;

use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Models\Trip;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A trip offered to one driver, open until `expires_at`.
 *
 * @property int $id
 * @property int $trip_id
 * @property int $driver_id
 * @property OfferStatus $status
 * @property float $score lower is better
 * @property int $eta_to_branch_s
 * @property int $earnings minor units, what the driver would earn
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $responded_at
 * @property string|null $decline_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Trip $trip
 * @property-read Driver $driver
 */
class DriverOffer extends Model
{
    protected $fillable = ['trip_id', 'driver_id', 'status', 'score', 'eta_to_branch_s', 'earnings', 'expires_at', 'responded_at', 'decline_reason'];

    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class,
            'score' => 'float',
            'eta_to_branch_s' => 'integer',
            'earnings' => 'integer',
            'expires_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** Pending and not yet past its deadline. */
    public function isOpenAt(CarbonImmutable $now): bool
    {
        return $this->status === OfferStatus::Pending && $this->expires_at->greaterThan($now);
    }

    /** @return BelongsTo<Trip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
