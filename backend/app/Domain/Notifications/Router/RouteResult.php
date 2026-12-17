<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;

/** Where a routed notification got through (if anywhere), and its log rows. */
final readonly class RouteResult
{
    /**
     * @param  list<NotificationLog>  $logs
     */
    public function __construct(
        public ?NotificationChannel $reachedBy,
        public array $logs,
    ) {}

    /** The out-of-app channel that got through, if any. */
    public function reached(): bool
    {
        return $this->reachedBy !== null;
    }

    public function costMinor(): int
    {
        return array_sum(array_map(fn (NotificationLog $log) => $log->cost_minor, $this->logs));
    }
}
