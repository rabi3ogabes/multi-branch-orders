<?php

namespace App\Domain\Shared\Queue;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * For queued jobs and listeners: run the send work under the DeliveryGuard
 * (keyed by the job's uuid, stable across retries) and log a job that gave
 * up for good. The failed job itself stays in failed_jobs (the dead-letter
 * list in the admin panel) and counts towards the ops alert.
 *
 * The class using it needs InteractsWithQueue (for $this->job).
 */
trait ReliableQueueWork
{
    /**
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    protected function deliverOnce(\Closure $work): mixed
    {
        $uuid = $this->job?->uuid();

        return app(DeliveryGuard::class)->within(
            is_string($uuid) && $uuid !== '' ? static::class.':'.$uuid : null,
            $work,
        );
    }

    /**
     * Called by the queue after the last try (jobs get the exception; queued
     * listeners get the event, then the exception).
     */
    public function failed(mixed ...$arguments): void
    {
        $exception = null;
        foreach ($arguments as $argument) {
            if ($argument instanceof Throwable) {
                $exception = $argument;
            }
        }

        Log::error('Queued work failed for good: '.class_basename(static::class), [
            'job' => static::class,
            'uuid' => $this->job?->uuid(),
            'error' => $exception?->getMessage(),
            'exception' => $exception !== null ? $exception::class : null,
        ]);
    }
}
