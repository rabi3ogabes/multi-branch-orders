<?php

namespace App\Http\Resources\V1\Driver;

use App\Domain\Dispatch\Presenters\OfferPresenter;
use App\Domain\Drivers\Models\DriverOffer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An offer (D4). Shape: OfferPresenter.
 *
 * @property DriverOffer $resource
 */
class OfferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return OfferPresenter::present($this->resource);
    }
}
