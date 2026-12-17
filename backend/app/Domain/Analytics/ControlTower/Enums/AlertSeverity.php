<?php

namespace App\Domain\Analytics\ControlTower\Enums;

enum AlertSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case Critical = 'critical';

    public function label(?string $locale = null): string
    {
        return __('control_tower.severity.'.$this->value, [], $locale);
    }

    /** Accent colour of the feed card and badge. */
    public function color(): string
    {
        return match ($this) {
            self::Info => '#2563eb',
            self::Warning => '#d97706',
            self::Critical => '#dc2626',
        };
    }
}
