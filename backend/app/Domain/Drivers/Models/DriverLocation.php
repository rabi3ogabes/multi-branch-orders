<?php

namespace App\Domain\Drivers\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The sampled location history: at most one point per driver every 30 s.
 * Used to judge whether a driver is heading to the branch, and for audits.
 *
 * @property int $id
 * @property int $driver_id
 * @property float $lat
 * @property float $lng
 * @property float|null $accuracy_m
 * @property float|null $speed_kmh
 * @property int|null $heading
 * @property int|null $battery
 * @property int|null $trip_id
 * @property CarbonImmutable $recorded_at
 * @property CarbonImmutable|null $created_at
 * @property-read Driver $driver
 */
class DriverLocation extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['driver_id', 'lat', 'lng', 'accuracy_m', 'speed_kmh', 'heading', 'battery', 'trip_id', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'accuracy_m' => 'float',
            'speed_kmh' => 'float',
            'heading' => 'integer',
            'battery' => 'integer',
            'recorded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
