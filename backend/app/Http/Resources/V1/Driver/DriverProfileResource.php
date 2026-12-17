<?php

namespace App\Http\Resources\V1\Driver;

use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * D1: the driver's profile, status, open shift, cash and what they're on.
 *
 * @mixin Driver
 */
class DriverProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Driver $driver */
        $driver = $this->resource;
        $driver->loadMissing(['user', 'company', 'currentShift']);
        $shift = $driver->status === DriverStatus::Offline ? null : $driver->currentShift;
        $interval = (array) config('platform.dispatch.location_interval');

        $offerId = DriverOffer::query()
            ->where('driver_id', $driver->id)
            ->where('status', OfferStatus::Pending)
            ->where('expires_at', '>', CarbonImmutable::now())
            ->latest('id')
            ->value('id');

        return [
            'id' => $driver->id,
            'user_id' => $driver->user_id,
            'name' => $driver->user->name,
            'phone' => $driver->user->phone,
            'status' => $driver->status->value,
            'vehicle' => $driver->vehicle->value,
            'rating' => round($driver->rating, 2),
            'active' => $driver->active,
            'cash_in_hand' => $driver->cash_in_hand,
            'cash_limit' => $driver->cash_limit,
            'currency' => $driver->company->currency,
            'shift' => $shift === null ? null : [
                'id' => $shift->id,
                'started_at' => $shift->started_at->toIso8601ZuluString(),
                'orders_count' => $shift->orders_count,
                'earnings' => $shift->earnings,
                'cash_collected' => $shift->cash_collected,
            ],
            'current_offer_id' => $offerId === null ? null : (int) $offerId,
            'current_trip_id' => $driver->activeTrip()?->id,
            'location_interval' => [
                'on_trip_s' => (int) ($interval['on_trip_s'] ?? 4),
                'idle_s' => (int) ($interval['idle_s'] ?? 45),
            ],
        ];
    }
}
