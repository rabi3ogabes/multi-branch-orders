<?php

namespace App\Domain\Notifications\Enums;

/**
 * Delivery channels, cheapest first. The NotificationRouter walks them in this order.
 */
enum NotificationChannel: string
{
    case InApp = 'in_app';
    case Push = 'push';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
}
