<?php

namespace App\Domain\Notifications\Push;

/**
 * A data-only push. Every value is a string (FCM data payloads are string
 * maps); the app builds its own notification or alarm from them.
 */
final readonly class PushMessage
{
    /**
     * @param  array<string, string>  $data
     */
    public function __construct(
        public array $data,
        public bool $highPriority = true,
    ) {}
}
