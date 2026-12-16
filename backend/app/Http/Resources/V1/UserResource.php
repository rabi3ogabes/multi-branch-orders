<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'type' => $this->type->value,
            'locale' => $this->locale,
            'roles' => $this->getRoleNames()->values(),
            'branches' => $this->whenLoaded('branches', fn () => $this->branches->map(fn ($branch) => [
                'id' => $branch->id,
                'brand_id' => $branch->brand_id,
                'name' => $branch->localized('name'),
                'role' => $branch->pivot?->getAttribute('role'),
            ])->values()),
        ];
    }
}
