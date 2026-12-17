<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\BranchStock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ToggleStockRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The stock screen: what the branch sells and what has run out.
 */
class BranchStockController extends Controller
{
    public function index(Request $request, Branch $branch, BranchStock $stock): JsonResponse
    {
        $this->authorize('operate', $branch);

        return response()->json(['data' => $stock->board($branch, app()->getLocale())]);
    }

    public function update(ToggleStockRequest $request, Branch $branch, BranchStock $stock): JsonResponse
    {
        $this->authorize('operate', $branch);

        $item = $stock->toggle(
            $branch,
            (string) $request->validated('type'),
            (int) $request->validated('id'),
            (bool) $request->validated('available'),
            (string) ($request->validated('until') ?? BranchStock::UNTIL_MANUAL),
        );

        return response()->json(['data' => $item]);
    }
}
