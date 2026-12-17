<?php

namespace App\Domain\Ops;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\Factory as QueueFactory;
use Illuminate\Support\Facades\DB;

/**
 * Queue figures for the health check and the ops alerts: how long the
 * oldest waiting job has waited (database, Redis and SQS queues know it;
 * sync has no backlog) and how many jobs failed recently.
 */
final class QueueMonitor
{
    public function __construct(private readonly QueueFactory $queues) {}

    /**
     * Seconds the oldest pending job of the default queue has waited, null
     * when the queue is empty or cannot tell.
     */
    public function oldestPendingSeconds(?CarbonImmutable $now = null): ?int
    {
        $connection = (string) config('queue.default');
        $queue = config('queue.connections.'.$connection.'.queue');
        $created = $this->queues->connection($connection)->creationTimeOfOldestPendingJob(is_string($queue) ? $queue : null);

        if (! is_numeric($created)) {
            return null;
        }

        return max(0, ($now ?? CarbonImmutable::now())->getTimestamp() - (int) $created);
    }

    /** Jobs that failed since $since (failed_jobs table). */
    public function failedSince(CarbonImmutable $since): int
    {
        return DB::table($this->failedTable())->where('failed_at', '>=', $since)->count();
    }

    public function failedTable(): string
    {
        return (string) config('queue.failed.table', 'failed_jobs');
    }
}
