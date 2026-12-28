<?php

namespace App\Domain\Notifications\Push;

/**
 * A push. Every data value is a string (FCM data payloads are string maps).
 *
 * Without a notification block it is data-only, as every push before
 * Phase 6: the app builds its own notification or alarm from the data (the
 * restaurant tablet's ringing, the driver's offer). With one, the operating
 * system shows the title and body itself while the app is in the background,
 * and a tap opens `link` (a path such as /orders/K7Q4MZ, or an absolute URL).
 * `collapseKey` lets a newer push replace an older one (one per order).
 * `channel` is the Android notification channel (`offers`), when it isn't the
 * app's default one; a customer can silence offers and keep order updates.
 */
final readonly class PushMessage
{
    /**
     * @param  array<string, string>  $data
     */
    public function __construct(
        public array $data,
        public bool $highPriority = true,
        public ?PushNotification $notification = null,
        public ?string $link = null,
        public ?string $collapseKey = null,
        public ?string $channel = null,
    ) {}

    public function isDataOnly(): bool
    {
        return $this->notification === null;
    }
}
