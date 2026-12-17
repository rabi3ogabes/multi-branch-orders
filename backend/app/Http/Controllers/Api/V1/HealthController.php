<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ops\HealthReport;
use App\Domain\Ops\OpsAlerts;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Liveness + dependency check used by the apps' launch screens, uptime
 * monitors and load balancers (see HealthReport for the layers). 503 when
 * the database or cache fails; with ?strict=1 also when ops are degraded.
 *
 * A stale scheduler cannot report itself (its own alerts run on it), so the
 * monitors polling this endpoint are what notice it: after the response is
 * sent, HQ is alerted (with a cooldown).
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthReport $report): JsonResponse
    {
        $result = $report->build();

        if (! $result['down'] && ($result['body']['ops']['scheduler']['status'] ?? null) === 'stale') {
            dispatch(fn (OpsAlerts $alerts) => $alerts->checkScheduler())->afterResponse();
        }

        $failing = $result['down'] || ($result['degraded'] && $request->boolean('strict'));

        return response()->json($result['body'], $failing ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
