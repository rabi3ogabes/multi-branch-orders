<?php

namespace App\Domain\Access\Enums;

enum RequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return __("admin_access.statuses.{$this->value}");
    }

    /** Filament colour of the status badge. */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Declined => 'danger',
            self::Withdrawn => 'gray',
        };
    }
}
