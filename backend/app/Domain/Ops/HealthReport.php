<?php

namespace App\Domain\Ops;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * What GET /api/v1/health reports. Two layers:
 *
 * - `checks` (database, cache): the apps need these to work at all. Either
 *   failing makes `status` "down" and the answer 503. The apps' launch
 *   screens read only `status` and `checks`.
 * - `ops` (queue backlog, scheduler heartbeat, failed jobs in the last
 *   hour): problems here make `ops.status` "degraded" but keep 200, so the
 *   apps stay usable while HQ is alerted. Monitors that want a 503 for a
 *   degraded server call /api/v1/health?strict=1.
 *
 * Only figures and states are reported: no hosts, versions of
 * dependencies, credentials or error messages (those go to the log).
 */
final class HealthReport
{
    public function __construct(
        private readonly Heartbeat $heartbeat,
        private readonly QueueMonitor $queue,
    ) {}

    /**
     * @return array{down: bool, degraded: bool, body: array<string, mixed>}
     */
    public function build(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $checks = [
            'database' => $this->probe('database', fn () => DB::select('select 1')),
            'cache' => $this->probe('cache', function (): void {
                $probe = 'health:'.Str::random(8);
                Cache::put($probe, 'ok', 10);
                if (Cache::pull($probe) !== 'ok') {
                    throw new \RuntimeException('Cache round trip failed.');
                }
            }),
        ];
        $down = in_array('fail', $checks, true);

        $ops = [
            'queue' => $this->queueCheck($now),
            'scheduler' => $this->schedulerCheck($now),
            'failed_jobs' => $this->failedJobsCheck($now),
        ];
        $degraded = collect($ops)->contains(fn (array $check): bool => $check['status'] !== 'ok');

        return [
            'down' => $down,
            'degraded' => $degraded,
            'body' => [
                'status' => $down ? 'down' : 'ok',
                'version' => config('platform.version'),
                'checks' => $checks,
                'ops' => ['status' => $degraded ? 'degraded' : 'ok', ...$ops],
                'time' => $now->toIso8601String(),
            ],
        ];
    }

    /** @return array{status: string, oldest_pending_seconds: int|null} */
    private function queueCheck(CarbonImmutable $now): array
    {
        try {
            $age = $this->queue->oldestPendingSeconds($now);
        } catch (Throwable $e) {
            $this->logFailure('queue', $e);

            return ['status' => 'fail', 'oldest_pending_seconds' => null];
        }

        return [
            'status' => $age !== null && $age > OpsSettings::queueBacklogSeconds() ? 'backlog' : 'ok',
            'oldest_pending_seconds' => $age,
        ];
    }

    /** @return array{status: string, last_run_minutes_ago: int|null} */
    private function schedulerCheck(CarbonImmutable $now): array
    {
        try {
            $age = $this->heartbeat->ageMinutes($now);
        } catch (Throwable $e) {
            $this->logFailure('scheduler', $e);

            return ['status' => 'fail', 'last_run_minutes_ago' => null];
        }

        return [
            'status' => $this->heartbeat->isStale($now) ? 'stale' : 'ok',
            'last_run_minutes_ago' => $age,
        ];
    }

    /** @return array{status: string, last_hour: int|null} */
    private function failedJobsCheck(CarbonImmutable $now): array
    {
        try {
            $count = $this->queue->failedSince($now->subHour());
        } catch (Throwable $e) {
            $this->logFailure('failed_jobs', $e);

            return ['status' => 'fail', 'last_hour' => null];
        }

        return [
            'status' => $count >= OpsSettings::failedJobsThreshold() ? 'failing' : 'ok',
            'last_hour' => $count,
        ];
    }

    private function probe(string $name, callable $probe): string
    {
        try {
            $probe();

            return 'ok';
        } catch (Throwable $e) {
            $this->logFailure($name, $e);

            return 'fail';
        }
    }

    private function logFailure(string $check, Throwable $e): void
    {
        Log::warning('Health check failed', ['check' => $check, 'error' => $e->getMessage()]);
    }
}
