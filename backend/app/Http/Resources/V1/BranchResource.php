<?php

namespace App\Http\Resources\V1;

use App\Domain\Branches\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Branch
 */
class BranchResource extends JsonResource
{
    public bool $withZone = false;

    public ?float $distanceKm = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $now = CarbonImmutable::now();
        $hours = $this->hours();
        $isOpen = $hours->isOpenAt($now);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'brand_id' => $this->brand_id,
            'brand' => new BrandResource($this->whenLoaded('brand')),
            'name' => $this->localized('name'),
            'address' => $this->localized('address') ?: null,
            'phone' => $this->phone,
            'location' => ['lat' => $this->lat, 'lng' => $this->lng],
            'timezone' => $this->timezone,
            'status' => $this->effectiveStatus($now)->value,
            'is_open_now' => $isOpen,
            // Branch::acceptsOrdersAt() with the hours already resolved above.
            'accepts_orders' => $this->is_active && $this->effectiveStatus($now)->acceptsOrders() && $isOpen,
            'closes_at' => $hours->closesAt($now)?->toIso8601ZuluString(),
            'next_opening_at' => $isOpen ? null : $hours->nextOpening($now)?->toIso8601ZuluString(),
            'busy_extra_minutes' => $this->effectiveStatus($now)->value === 'busy' ? $this->busy_extra_minutes : 0,
            'opening_hours' => $this->opening_hours ?? (object) [],
            'google_review_url' => $this->google_review_url,
            'distance_km' => $this->when($this->distanceKm !== null, $this->distanceKm),
            'delivery_zone' => $this->when($this->withZone, $this->delivery_zone),
        ];
    }

    public function withZone(): self
    {
        $this->withZone = true;

        return $this;
    }

    public function distance(float $km): self
    {
        $this->distanceKm = $km;

        return $this;
    }
}
