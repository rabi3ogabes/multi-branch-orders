<?php

namespace App\Domain\Marketing\Broadcasts;

/**
 * draft → scheduled → sending → sent; draft or scheduled → cancelled.
 * A sending broadcast may also be cancelled: the rest of its audience is
 * not messaged.
 */
enum BroadcastStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('marketing.broadcasts.status.'.$this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Scheduled => 'info',
            self::Sending => 'warning',
            self::Sent => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** Still editable in the admin. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Scheduled;
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::Draft, self::Scheduled, self::Sending], true);
    }
}
