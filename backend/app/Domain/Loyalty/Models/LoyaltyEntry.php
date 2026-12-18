<?php

namespace App\Domain\Loyalty\Models;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement of a customer's points. Rows are only ever appended (by
 * LoyaltyService), so the ledger explains every balance.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $company_id
 * @property int|null $order_id
 * @property int|null $partner_id
 * @property string|null $external_ref the partner's own order reference
 * @property LedgerType $type
 * @property int $points signed
 * @property int $balance_after
 * @property string|null $note
 * @property CarbonImmutable|null $created_at
 * @property-read Customer $customer
 * @property-read Order|null $order
 * @property-read LoyaltyPartner|null $partner
 */
class LoyaltyEntry extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'loyalty_ledger';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => LedgerType::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<LoyaltyPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(LoyaltyPartner::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
