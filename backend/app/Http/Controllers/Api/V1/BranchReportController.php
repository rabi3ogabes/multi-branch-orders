<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Reports\BranchReports;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReportDateRequest;
use Illuminate\Http\JsonResponse;

/**
 * The manager's day: KPIs and the cash summary.
 */
class BranchReportController extends Controller
{
    /** Decimals stay decimals (13.0, not 13), so typed clients read a double. */
    private const JSON = JSON_PRESERVE_ZERO_FRACTION;

    public function kpis(ReportDateRequest $request, Branch $branch, BranchReports $reports): JsonResponse
    {
        $this->authorize('operate', $branch);

        return response()->json(['data' => $reports->kpis($branch, $this->date($request, $branch, $reports))], 200, [], self::JSON);
    }

    public function cash(ReportDateRequest $request, Branch $branch, BranchReports $reports): JsonResponse
    {
        $this->authorize('operate', $branch);

        return response()->json(['data' => $reports->cash($branch, $this->date($request, $branch, $reports))], 200, [], self::JSON);
    }

    private function date(ReportDateRequest $request, Branch $branch, BranchReports $reports): string
    {
        $date = $request->validated('date');

        return is_string($date) ? $date : $reports->today($branch);
    }
}
