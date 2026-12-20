<?php

namespace App\Http\Resources\V1;

use App\Domain\Branches\Models\Brand;
use App\Domain\Seo\Thumbnails;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Brand
 */
class BrandResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->localized('name'),
            'tagline' => $this->localized('tagline') ?: null,
            'logo_url' => $this->logo_path ? asset('storage/'.$this->logo_path) : null,
            'cover_url' => app(Thumbnails::class)->asset($this->cover_path, Thumbnails::COVER),
            'colors' => $this->colors ?? (object) [],
            'branches' => BranchResource::collection($this->whenLoaded('branches')),
        ];
    }
}
