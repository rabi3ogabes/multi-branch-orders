<?php

namespace App\Domain\Dispatch;

use App\Domain\Drivers\Enums\CashEntryType;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverCashEntry;
use App\Domain\Drivers\Models\DriverShift;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The cash a driver carries: COD collected at the door (+), cash handed in
 * at shift close (−) and HQ adjustments. Every change writes one ledger
 * row with the balance after it and moves drivers.cash_in_hand to match.
 */
final class CashLedger
{
    public function collect(Driver $driver, Order $order, int $amount): DriverCashEntry
    {
        return DB::transaction(function () use ($driver, $order, $amount) {
            $entry = $this->write($driver, CashEntryType::CodCollected, $amount, $order->id, null);

            if ($entry->shift_id !== null) {
                DriverShift::withoutGlobalScopes()->whereKey($entry->shift_id)->increment('cash_collected', $amount);
            }

            return $entry;
        });
    }

    /**
     * Shift close reconciliation (HQ): the driver hands in $amount.
     */
    public function handIn(DriverShift $shift, int $amount, User $by, ?string $notes = null, ?CarbonImmutable $now = null): DriverCashEntry
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($shift, $amount, $by, $notes, $now) {
            $driver = Driver::withoutGlobalScopes()->findOrFail($shift->driver_id);
            $entry = $this->write($driver, CashEntryType::HandedIn, -abs($amount), null, $by->id, $shift->id);

            $shift->forceFill([
                'cash_handed_in' => $shift->cash_handed_in + abs($amount),
                'reconciled_at' => $now,
                'reconciled_by' => $by->id,
                'notes' => $notes ?? $shift->notes,
            ])->save();

            return $entry;
        });
    }

    /** An HQ correction, positive or negative. */
    public function adjust(Driver $driver, int $amount, User $by): DriverCashEntry
    {
        return DB::transaction(fn () => $this->write($driver, CashEntryType::Adjustment, $amount, null, $by->id));
    }

    private function write(Driver $driver, CashEntryType $type, int $amount, ?int $orderId, ?int $by, ?int $shiftId = null): DriverCashEntry
    {
        $locked = Driver::withoutGlobalScopes()->lockForUpdate()->findOrFail($driver->id);
        $balance = $locked->cash_in_hand + $amount;
        $locked->forceFill(['cash_in_hand' => $balance])->save();
        $driver->setRawAttributes($locked->getAttributes(), true);

        return DriverCashEntry::withoutGlobalScopes()->create([
            'driver_id' => $locked->id,
            'company_id' => $locked->company_id,
            'shift_id' => $shiftId ?? $locked->current_shift_id,
            'order_id' => $orderId,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $balance,
            'created_by' => $by,
        ]);
    }
}
