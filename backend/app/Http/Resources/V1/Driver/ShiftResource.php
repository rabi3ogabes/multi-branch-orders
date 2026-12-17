<?php

namespace App\Http\Resources\V1\Driver;

use App\Domain\Drivers\Models\DriverShift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * D14: one shift in the driver's history.
 *
 * @mixin DriverShift
 */
class ShiftResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'started_at' => $this->started_at->toIso8601ZuluString(),
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'orders_count' => $this->orders_count,
            'distance_km' => round($this->distance_km, 2),
            'earnings' => $this->earnings,
            'cash_collected' => $this->cash_collected,
            'cash_handed_in' => $this->cash_handed_in,
            'reconciled' => $this->reconciled_at !== null,
        ];
    }
}
