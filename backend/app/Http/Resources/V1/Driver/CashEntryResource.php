<?php

namespace App\Http\Resources\V1\Driver;

use App\Domain\Drivers\Models\DriverCashEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * D15: one row of the driver's cash ledger.
 *
 * @mixin DriverCashEntry
 */
class CashEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount' => $this->amount,
            'balance_after' => $this->balance_after,
            'order_code' => $this->order?->code,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
