<?php

namespace App\Domain\Drivers\Models;

use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stretch online, from "go online" to "go offline". Totals grow as trips
 * complete and are recounted when the shift closes; HQ reconciles the cash.
 *
 * @property int $id
 * @property int $driver_id
 * @property int $company_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property int $orders_count
 * @property float $distance_km
 * @property int $earnings
 * @property int $cash_collected
 * @property int $cash_handed_in
 * @property CarbonImmutable|null $reconciled_at
 * @property int|null $reconciled_by
 * @property string|null $notes
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Driver $driver
 * @property-read User|null $reconciler
 */
class DriverShift extends Model implements TenantOwned
{
    use BelongsToTenant;

    protected $fillable = [
        'driver_id', 'company_id', 'started_at', 'ended_at', 'orders_count', 'distance_km', 'earnings',
        'cash_collected', 'cash_handed_in', 'reconciled_at', 'reconciled_by', 'notes',
    ];

    public static function tenantKey(): array
    {
        return ['company_id', 'company'];
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'orders_count' => 'integer',
            'distance_km' => 'float',
            'earnings' => 'integer',
            'cash_collected' => 'integer',
            'cash_handed_in' => 'integer',
            'reconciled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }

    public function isReconciled(): bool
    {
        return $this->reconciled_at !== null;
    }

    /** Minutes of this shift that fall inside [$from, $to). */
    public function minutesWithin(CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): int
    {
        $start = $this->started_at->max($from);
        $end = ($this->ended_at ?? $now)->min($to);

        return $end->greaterThan($start) ? (int) floor($start->diffInSeconds($end) / 60) : 0;
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reconciler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }
}
