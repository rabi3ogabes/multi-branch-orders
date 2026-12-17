<?php

namespace App\Http\Resources\V1;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Support\PrepTimePredictor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A branch as its staff see it in the restaurant app: live status, the
 * signed-in user's role there, and how many orders are open. Needs `brand`
 * loaded and the `open_orders` count.
 *
 * @mixin Branch
 */
class StaffBranchResource extends JsonResource
{
    public string $role = 'branch_staff';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $now = CarbonImmutable::now();
        $status = $this->effectiveStatus($now);
        $colors = $this->brand->colors ?? [];

        return [
            'id' => $this->id,
            'name' => $this->localized('name'),
            'brand' => [
                'id' => $this->brand->id,
                'name' => $this->brand->localized('name'),
                'primary_color' => $colors['primary'] ?? null,
                'logo_url' => $this->brand->logo_path ? asset('storage/'.$this->brand->logo_path) : null,
            ],
            'status' => $status->value,
            'busy_extra_minutes' => app(PrepTimePredictor::class)->busyExtra($this->resource),
            'paused_until' => in_array($status, [BranchStatus::Paused, BranchStatus::Closed], true)
                ? $this->paused_until?->toIso8601ZuluString()
                : null,
            'auto_accept' => $this->auto_accept,
            'timezone' => $this->timezone,
            'role' => $this->role,
            'open_orders' => (int) $this->getAttribute('open_orders'),
        ];
    }

    public function as(string $role): self
    {
        $this->role = $role;

        return $this;
    }
}
