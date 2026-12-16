<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Liveness + dependency check used by the apps' launch screens and by
 * uptime monitors / load balancers. Returns 503 when any check fails.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->check(fn () => DB::select('select 1')),
            'cache' => $this->check(function (): void {
                $probe = 'health:'.Str::random(8);
                Cache::put($probe, 'ok', 10);
                if (Cache::pull($probe) !== 'ok') {
                    throw new \RuntimeException('Cache round trip failed.');
                }
            }),
        ];

        $healthy = ! in_array('fail', $checks, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'version' => config('platform.version'),
            'checks' => $checks,
            'time' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }

    private function check(callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable $e) {
            Log::warning('Health check failed', ['error' => $e->getMessage()]);

            return 'fail';
        }
    }
}
