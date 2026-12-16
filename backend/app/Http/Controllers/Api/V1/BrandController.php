<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Brand;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BrandResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BrandController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return BrandResource::collection(
            Brand::where('is_active', true)->orderBy('sort')->orderBy('id')->get()
        );
    }

    public function show(Brand $brand): BrandResource
    {
        abort_unless($brand->is_active, 404);

        $brand->load(['branches' => fn ($q) => $q->where('is_active', true)->with('hourExceptions')]);

        return new BrandResource($brand);
    }
}
