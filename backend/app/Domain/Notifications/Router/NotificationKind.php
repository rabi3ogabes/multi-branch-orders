<?php

namespace App\Domain\Notifications\Router;

/**
 * What a notification is for. Decides which preferences apply and which
 * setting may allow a paid WhatsApp template when the free window is closed.
 */
enum NotificationKind: string
{
    case OrderUpdate = 'order_update';
    case ManagerAlert = 'manager_alert';
    case DailySummary = 'daily_summary';
    case Marketing = 'marketing';

    /** The setting that allows a paid template outside the window (default off). */
    public function paidWhatsAppSetting(): string
    {
        return match ($this) {
            self::OrderUpdate => 'notifications.paid_whatsapp_order_updates',
            self::ManagerAlert => 'notifications.paid_whatsapp_manager_alerts',
            self::DailySummary => 'notifications.paid_whatsapp_daily_summary',
            self::Marketing => 'notifications.paid_whatsapp_marketing',
        };
    }
}
