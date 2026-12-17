<?php

namespace App\Domain\Notifications\Push;

/**
 * The visible part of a push: what the phone's tray (or the browser) shows
 * when the app is in the background. Already localized for its devices.
 */
final readonly class PushNotification
{
    public function __construct(
        public string $title,
        public string $body,
    ) {}
}
