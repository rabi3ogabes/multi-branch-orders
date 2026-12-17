<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\Preferences\ChannelPreferences;
use App\Models\User;

/** A person to reach, with the channels they allow for this notification. */
final readonly class Recipient
{
    public function __construct(
        public User $user,
        public ChannelPreferences $preferences,
    ) {}

    /** Staff (managers): every channel, WhatsApp still subject to STOP. */
    public static function staff(User $user): self
    {
        return new self($user, ChannelPreferences::all());
    }
}
