<?php

namespace App\Domain\Drivers\Models;

use App\Domain\Drivers\Enums\CashEntryType;
use App\Domain\Orders\Models\Order;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A row of the driver cash ledger. Append-only: write through CashLedger.
 *
 * @property int $id
 * @property int $driver_id
 * @property int $company_id
 * @property int|null $shift_id
 * @property int|null $order_id
 * @property CashEntryType $type
 * @property int $amount signed minor units: collected +, handed in −
 * @property int $balance_after the driver's cash in hand after this row
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Driver $driver
 * @property-read Order|null $order
 * @property-read User|null $creator
 */
class DriverCashEntry extends Model implements TenantOwned
{
    use BelongsToTenant;

    protected $table = 'driver_cash_ledger';

    protected $fillable = ['driver_id', 'company_id', 'shift_id', 'order_id', 'type', 'amount', 'balance_after', 'created_by'];

    public static function tenantKey(): array
    {
        return ['company_id', 'company'];
    }

    protected function casts(): array
    {
        return [
            'type' => CashEntryType::class,
            'amount' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
