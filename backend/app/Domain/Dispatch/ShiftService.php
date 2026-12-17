<?php

namespace App\Domain\Dispatch;

use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\OfferWithdrawReason;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Events\OfferWithdrawn;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\CashEntryType;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverCashEntry;
use App\Domain\Drivers\Models\DriverEarning;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Drivers\Models\DriverShift;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Going online opens a shift; going offline closes it and recounts its
 * totals from the earnings and cash rows. A driver on a trip can't go
 * offline.
 */
final class ShiftService
{
    public function __construct(private readonly DriverLocator $locator) {}

    public function goOnline(Driver $driver, ?CarbonImmutable $now = null): Driver
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($driver, $now) {
            $locked = $this->lock($driver);
            if ($locked->status !== DriverStatus::Offline) {
                return $this->sync($driver, $locked);
            }

            if ($locked->current_shift_id === null) {
                $shift = DriverShift::withoutGlobalScopes()->create([
                    'driver_id' => $locked->id,
                    'company_id' => $locked->company_id,
                    'started_at' => $now,
                ]);
                $locked->current_shift_id = $shift->id;
            }
            $locked->status = DriverStatus::Available;
            $locked->save();

            return $this->sync($driver, $locked);
        });
    }

    /**
     * @throws DispatchError 409 while on a trip
     */
    public function goOffline(Driver $driver, ?CarbonImmutable $now = null): Driver
    {
        $now ??= CarbonImmutable::now();

        if ($driver->status === DriverStatus::OnTrip || $driver->activeTrip() !== null) {
            throw DispatchError::status(__('driver.errors.offline_on_trip'));
        }

        return $this->forceOffline($driver, $now);
    }

    /**
     * Offline whatever the status: the driver stopped, or the system lost
     * them. Open offers are withdrawn and the shift is closed.
     */
    public function forceOffline(Driver $driver, ?CarbonImmutable $now = null): Driver
    {
        $now ??= CarbonImmutable::now();

        $result = DB::transaction(function () use ($driver, $now) {
            $locked = $this->lock($driver);
            if ($locked->status === DriverStatus::Offline && $locked->current_shift_id === null) {
                return $this->sync($driver, $locked);
            }

            $this->releaseOffers($locked);

            if ($locked->current_shift_id !== null) {
                $shift = DriverShift::withoutGlobalScopes()->find($locked->current_shift_id);
                if ($shift !== null) {
                    $this->close($shift, $now);
                }
            }

            $locked->forceFill(['status' => DriverStatus::Offline, 'current_shift_id' => null])->save();

            return $this->sync($driver, $locked);
        });

        $this->locator->remove($result);

        return $result;
    }

    /** Add a completed trip to the open shift. */
    public function recordTrip(Driver $driver, int $orders, float $distanceKm, int $earnings): void
    {
        if ($driver->current_shift_id === null) {
            return;
        }

        DriverShift::withoutGlobalScopes()->whereKey($driver->current_shift_id)->incrementEach([
            'orders_count' => max(0, $orders),
            'distance_km' => round(max(0.0, $distanceKm), 2),
            'earnings' => $earnings,
        ]);
    }

    /** Close a shift and recount its totals from the source rows. */
    public function close(DriverShift $shift, CarbonImmutable $now): DriverShift
    {
        $tripIds = DriverEarning::withoutGlobalScopes()
            ->where('shift_id', $shift->id)
            ->whereNotNull('trip_id')
            ->distinct()
            ->pluck('trip_id');

        $shift->forceFill([
            'ended_at' => $shift->ended_at ?? $now,
            'earnings' => (int) DriverEarning::withoutGlobalScopes()->where('shift_id', $shift->id)->sum('amount'),
            'cash_collected' => (int) DriverCashEntry::withoutGlobalScopes()
                ->where('shift_id', $shift->id)
                ->where('type', CashEntryType::CodCollected)
                ->sum('amount'),
            'orders_count' => Order::withoutGlobalScopes()->whereIn('trip_id', $tripIds)->count(),
            'distance_km' => round((float) Trip::withoutGlobalScopes()->whereIn('id', $tripIds)->sum('distance_km'), 2),
        ])->save();

        return $shift;
    }

    /** Pending offers go back to the dispatcher (no miss counted). */
    private function releaseOffers(Driver $driver): void
    {
        DriverOffer::query()
            ->where('driver_id', $driver->id)
            ->where('status', OfferStatus::Pending)
            ->get()
            ->each(function (DriverOffer $offer) use ($driver) {
                $offer->forceFill(['status' => OfferStatus::Withdrawn])->save();
                Trip::withoutGlobalScopes()
                    ->whereKey($offer->trip_id)
                    ->where('status', TripStatus::Offering)
                    ->update(['status' => TripStatus::Pending]);
                OfferWithdrawn::dispatch($driver->user_id, $offer->id, OfferWithdrawReason::Cancelled);
            });
    }

    private function lock(Driver $driver): Driver
    {
        return Driver::withoutGlobalScopes()->lockForUpdate()->findOrFail($driver->id);
    }

    private function sync(Driver $driver, Driver $locked): Driver
    {
        $driver->setRawAttributes($locked->getAttributes(), true);

        return $driver;
    }
}
