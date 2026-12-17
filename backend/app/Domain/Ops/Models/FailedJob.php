<?php

namespace App\Domain\Ops\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of Laravel's failed_jobs table (the dead-letter list), read by the
 * admin panel's Failed jobs page. Retrying or forgetting goes through the
 * queue:retry / queue:forget commands, never by editing rows here.
 *
 * @property int $id
 * @property string $uuid
 * @property string $connection
 * @property string $queue
 * @property array<string, mixed> $payload
 * @property string $exception
 * @property CarbonImmutable $failed_at
 */
class FailedJob extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    public function getTable(): string
    {
        return (string) config('queue.failed.table', 'failed_jobs');
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'failed_at' => 'immutable_datetime',
        ];
    }

    /** The job's class (or the listener it ran), without the namespace. */
    public function jobName(): string
    {
        $name = $this->payload['displayName'] ?? null;

        return is_string($name) && $name !== '' ? class_basename($name) : '—';
    }

    public function attempts(): int
    {
        $attempts = $this->payload['attempts'] ?? 0;

        return is_numeric($attempts) ? (int) $attempts : 0;
    }

    /**
     * The exception's class and first line, cut short. The stack trace and
     * the job's data stay out of the panel (they may hold another tenant's
     * details); they are in the database row and the logs.
     */
    public function errorSummary(): string
    {
        $first = strtok($this->exception, "\n");

        return mb_strimwidth($first === false ? '' : trim($first), 0, 180, '…');
    }
}
