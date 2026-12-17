<?php

namespace App\Http\Resources\V1\Driver;

use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\Presenters\TripPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A driver's trip (D5, D7–D12). Shape: TripPresenter.
 *
 * @property Trip $resource
 */
class TripResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return TripPresenter::present($this->resource);
    }
}
