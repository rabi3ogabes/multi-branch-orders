<?php

namespace App\Domain\Shared\Queue;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Makes retried queue work send each message once.
 *
 * A queued job keeps its uuid across retries. While a job runs inside
 * within(), every send step it reaches gets a key (job + step, e.g. one
 * notification to one person). A step that already completed in an earlier
 * try is skipped and its recorded outcome returned, so a job that failed
 * halfway (say, after alerting two of three managers) resumes instead of
 * repeating itself. Outside within() (synchronous code) nothing is guarded.
 *
 * The scope is process-wide and restored when within() returns, so it
 * survives the container dropping scoped instances between (nested) jobs
 * and never leaks from one job into the next.
 */
final class DeliveryGuard
{
    /** How long a completed step is remembered: longer than any retry backoff. */
    public const TTL_HOURS = 48;

    private static ?string $scope = null;

    public function __construct(private readonly Cache $cache) {}

    /**
     * Runs $work with every send step guarded under $scope (null: unguarded).
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function within(?string $scope, Closure $work): mixed
    {
        $previous = self::$scope;
        self::$scope = $scope;

        try {
            return $work();
        } finally {
            self::$scope = $previous;
        }
    }

    /** The cache key of a step in the current scope, null when unguarded. */
    public function key(string $step): ?string
    {
        return self::$scope === null ? null : 'delivered:'.hash('sha256', self::$scope.'|'.$step);
    }

    /** The recorded outcome of a completed step, null when it has not completed. */
    public function recall(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }
        $value = $this->cache->get($key);

        return is_string($value) ? $value : null;
    }

    public function remember(?string $key, string $outcome = 'done'): void
    {
        if ($key !== null) {
            $this->cache->put($key, $outcome, now()->addHours(self::TTL_HOURS));
        }
    }

    /**
     * Runs a void send step once per scope.
     *
     * @param  Closure(): mixed  $send
     */
    public function once(string $step, Closure $send): void
    {
        $key = $this->key($step);
        if ($this->recall($key) !== null) {
            return;
        }

        $send();
        $this->remember($key);
    }
}
