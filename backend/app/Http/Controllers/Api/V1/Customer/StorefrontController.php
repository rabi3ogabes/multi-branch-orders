<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Storefronts;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** C2: a brand's theme, serving branch and full menu in one call. */
class StorefrontController extends Controller
{
    public function __invoke(Request $request, Brand $brand, Storefronts $storefronts): JsonResponse
    {
        abort_unless($brand->is_active, 404);

        $validated = $request->validate([
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            // The branch the customer chose; one of this brand's active branches.
            'branch_id' => ['nullable', 'integer'],
        ]);

        $storefront = $storefronts->storefront(
            $brand,
            isset($validated['lat']) ? (float) $validated['lat'] : null,
            isset($validated['lng']) ? (float) $validated['lng'] : null,
            app()->getLocale(),
            branchId: isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
        );
        abort_if($storefront === null, 404);

        return response()->json(['data' => $storefront]);
    }
}
