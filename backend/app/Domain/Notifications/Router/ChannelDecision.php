<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\WhatsApp\ApprovedTemplate;

/**
 * The selector's verdict on one channel: use it (in this order, at this
 * cost) or skip it, with the reason.
 */
final readonly class ChannelDecision
{
    public const SKIP_NO_IN_APP_SURFACE = 'no_in_app_surface';

    public const SKIP_IN_APP_SUFFICIENT = 'in_app_sufficient';

    public const SKIP_OPTED_OUT = 'opted_out';

    public const SKIP_NO_DEVICE = 'no_device';

    public const SKIP_UNAVAILABLE = 'whatsapp_unavailable';

    public const SKIP_NO_PHONE = 'no_phone';

    public const SKIP_STOPPED = 'replied_stop';

    public const SKIP_NO_WINDOW_MESSAGE = 'no_message_for_window';

    public const SKIP_WINDOW_CLOSED = 'window_closed_paid_not_allowed';

    public const SKIP_NO_TEMPLATE = 'no_approved_template';

    public const SKIP_NO_EMAIL = 'no_email';

    /** Logged at send time for candidates after the one that got through. */
    public const SKIP_ALREADY_REACHED = 'already_reached';

    private function __construct(
        public NotificationChannel $channel,
        public bool $use,
        public ?string $reason,
        public ?MessageCategory $category,
        public int $costMinor,
        public ?ApprovedTemplate $template,
    ) {}

    public static function use(NotificationChannel $channel, ?MessageCategory $category = null, int $costMinor = 0, ?ApprovedTemplate $template = null): self
    {
        return new self($channel, true, null, $category, $costMinor, $template);
    }

    public static function skip(NotificationChannel $channel, string $reason): self
    {
        return new self($channel, false, $reason, null, 0, null);
    }

    /** A WhatsApp send that uses an approved template rather than free text. */
    public function isTemplate(): bool
    {
        return $this->template !== null;
    }
}
