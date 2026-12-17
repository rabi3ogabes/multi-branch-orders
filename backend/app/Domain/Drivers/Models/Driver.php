<?php

namespace App\Domain\Drivers\Models;

use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Enums\Vehicle;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A driver's profile: one per driver user, owned by one company.
 *
 * Status, location and cash fields are written by the dispatch services
 * (ShiftService, LocationIngest, TripFlow, CashLedger); never set them
 * directly.
 *
 * @property int $id
 * @property int $user_id
 * @property int $company_id
 * @property Vehicle $vehicle
 * @property DriverStatus $status
 * @property float $rating
 * @property int $cash_in_hand minor units
 * @property int|null $cash_limit minor units; above it no new cash orders are offered
 * @property float|null $last_lat
 * @property float|null $last_lng
 * @property int|null $last_heading
 * @property float|null $last_speed_kmh
 * @property int|null $last_battery
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $last_order_at
 * @property int|null $current_shift_id
 * @property bool $active
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read Company $company
 * @property-read DriverShift|null $currentShift
 */
class Driver extends Model implements TenantOwned
{
    use BelongsToTenant;

    /** @use HasFactory<DriverFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id', 'company_id', 'vehicle', 'status', 'rating', 'cash_in_hand', 'cash_limit',
        'last_lat', 'last_lng', 'last_heading', 'last_speed_kmh', 'last_battery', 'last_seen_at',
        'last_order_at', 'current_shift_id', 'active',
    ];

    public static function tenantKey(): array
    {
        return ['company_id', 'company'];
    }

    protected function casts(): array
    {
        return [
            'vehicle' => Vehicle::class,
            'status' => DriverStatus::class,
            'rating' => 'float',
            'cash_in_hand' => 'integer',
            'cash_limit' => 'integer',
            'last_lat' => 'float',
            'last_lng' => 'float',
            'last_heading' => 'integer',
            'last_speed_kmh' => 'float',
            'last_battery' => 'integer',
            'last_seen_at' => 'immutable_datetime',
            'last_order_at' => 'immutable_datetime',
            'active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** The profile of a driver user, or null when HQ hasn't set one up. */
    public static function forUser(User $user): ?self
    {
        return self::withoutGlobalScopes()->where('user_id', $user->id)->first();
    }

    public function hasLocation(): bool
    {
        return $this->last_lat !== null && $this->last_lng !== null;
    }

    /** Seen by the server within $seconds of $now. */
    public function seenWithin(int $seconds, CarbonImmutable $now): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->greaterThanOrEqualTo($now->subSeconds($seconds));
    }

    /** The trip the driver is working on (assigned, at the branch or picked up). */
    public function activeTrip(): ?Trip
    {
        return Trip::withoutGlobalScopes()
            ->where('driver_id', $this->id)
            ->whereIn('status', TripStatus::driverActive())
            ->orderBy('id')
            ->first();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<DriverShift, $this> */
    public function currentShift(): BelongsTo
    {
        return $this->belongsTo(DriverShift::class, 'current_shift_id');
    }

    /** @return HasMany<DriverShift, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(DriverShift::class);
    }

    /** @return HasMany<Trip, $this> */
    public function trips(): HasMany
    {
        return $this->hasMany(Trip::class);
    }

    /** @return HasMany<DriverOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(DriverOffer::class);
    }

    /** @return HasMany<DriverEarning, $this> */
    public function earnings(): HasMany
    {
        return $this->hasMany(DriverEarning::class);
    }

    /** @return HasMany<DriverCashEntry, $this> */
    public function cashEntries(): HasMany
    {
        return $this->hasMany(DriverCashEntry::class);
    }

    protected static function newFactory(): DriverFactory
    {
        return DriverFactory::new();
    }
}
