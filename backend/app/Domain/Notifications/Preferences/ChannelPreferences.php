<?php

namespace App\Domain\Notifications\Preferences;

/** Which out-of-app channels a person allows for one kind of message. */
final readonly class ChannelPreferences
{
    public function __construct(
        public bool $push,
        public bool $whatsapp,
        public bool $email,
    ) {}

    /** Staff alerts: every channel, subject to the WhatsApp STOP rule. */
    public static function all(): self
    {
        return new self(true, true, true);
    }
}
