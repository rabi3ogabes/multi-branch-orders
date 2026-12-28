<?php

namespace App\Domain\Shared\Settings;

/**
 * The settings an admin may change, with their limits for the panel. Their
 * labels, help and groups are translated in lang/{locale}/admin_automation.php
 * (`groups.{group}`, `settings.{key}.label|help`, `suffixes.{suffix}`).
 * Defaults live in config/platform.php (`defaults`).
 *
 * An int setting with `options` is picked from that list instead of typed;
 * an option's label is `settings.{key}.options.{value}` when the language
 * file has one, else the number with its suffix (metres from 1000 as km).
 */
final class SettingDefinitions
{
    /**
     * @return array<string, array{group: string, type: 'bool'|'int'|'time'|'string', min?: int, max?: int, suffix?: string, options?: list<int>}>
     */
    public static function all(): array
    {
        return [
            'order.auto_accept' => ['group' => 'orders', 'type' => 'bool'],
            'order.acceptance_timeout_seconds' => ['group' => 'orders', 'type' => 'int', 'min' => 15, 'max' => 600, 'suffix' => 'sec'],
            'order.escalate_manager_after_seconds' => ['group' => 'orders', 'type' => 'int', 'min' => 30, 'max' => 900, 'suffix' => 'sec'],
            'order.reroute_after_seconds' => ['group' => 'orders', 'type' => 'int', 'min' => 60, 'max' => 1800, 'suffix' => 'sec'],
            'order.busy_extra_minutes' => ['group' => 'orders', 'type' => 'int', 'min' => 0, 'max' => 120, 'suffix' => 'min'],
            'order.queue_factor_minutes' => ['group' => 'orders', 'type' => 'int', 'min' => 0, 'max' => 15, 'suffix' => 'min'],
            'order.busy_at_percent' => ['group' => 'orders', 'type' => 'int', 'min' => 50, 'max' => 300, 'suffix' => '%'],
            'order.pause_at_percent' => ['group' => 'orders', 'type' => 'int', 'min' => 100, 'max' => 400, 'suffix' => '%'],
            'order.overload_pause_minutes' => ['group' => 'orders', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'order.reroute_unaccepted' => ['group' => 'orders', 'type' => 'bool'],
            'order.apology_coupon_percent' => ['group' => 'orders', 'type' => 'int', 'min' => 0, 'max' => 100, 'suffix' => '%'],
            'delivery.avg_speed_kmh' => ['group' => 'delivery', 'type' => 'int', 'min' => 5, 'max' => 80, 'suffix' => 'km/h'],
            'delivery.handoff_minutes' => ['group' => 'delivery', 'type' => 'int', 'min' => 0, 'max' => 20, 'suffix' => 'min'],
            'delivery.require_code' => ['group' => 'delivery', 'type' => 'bool'],
            // 0: "arrived" is trusted wherever the driver taps it.
            'delivery.arrival_radius_m' => [
                'group' => 'delivery', 'type' => 'int', 'min' => 0, 'max' => 10000, 'suffix' => 'm',
                'options' => [0, 10, 25, 50, 100, 200, 300, 500, 1000, 2000, 5000, 10000],
            ],
            'dispatch.offer_timeout_seconds' => ['group' => 'drivers', 'type' => 'int', 'min' => 10, 'max' => 120, 'suffix' => 'sec'],
            'dispatch.search_radius_km' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 30, 'suffix' => 'km'],
            'dispatch.max_radius_km' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 50, 'suffix' => 'km'],
            'dispatch.arrival_buffer_minutes' => ['group' => 'drivers', 'type' => 'int', 'min' => 0, 'max' => 15, 'suffix' => 'min'],
            'dispatch.max_orders_per_trip' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 5],
            'dispatch.max_batch_detour_minutes' => ['group' => 'drivers', 'type' => 'int', 'min' => 0, 'max' => 20, 'suffix' => 'min'],
            'dispatch.alert_after_minutes' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'dispatch.radius_step_km' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 10, 'suffix' => 'km'],
            'dispatch.reassign_offline_seconds' => ['group' => 'drivers', 'type' => 'int', 'min' => 30, 'max' => 900, 'suffix' => 'sec'],
            'dispatch.reassign_stalled_minutes' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 30, 'suffix' => 'min'],
            'dispatch.reoffer_after_minutes' => ['group' => 'drivers', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'driver_pay.base' => ['group' => 'driver_pay', 'type' => 'int', 'min' => 0, 'max' => 100000],
            'driver_pay.per_km' => ['group' => 'driver_pay', 'type' => 'int', 'min' => 0, 'max' => 10000],
            'driver_pay.per_extra_order' => ['group' => 'driver_pay', 'type' => 'int', 'min' => 0, 'max' => 10000],
            'driver_pay.peak_bonus' => ['group' => 'driver_pay', 'type' => 'int', 'min' => 0, 'max' => 100000],
            'driver_pay.peak_hours' => ['group' => 'driver_pay', 'type' => 'string'],
            'loyalty.enabled' => ['group' => 'loyalty', 'type' => 'bool'],
            'loyalty.points_per_unit' => ['group' => 'loyalty', 'type' => 'int', 'min' => 0, 'max' => 100],
            'loyalty.point_value' => ['group' => 'loyalty', 'type' => 'int', 'min' => 1, 'max' => 1000],
            'loyalty.max_redeem_percent' => ['group' => 'loyalty', 'type' => 'int', 'min' => 0, 'max' => 100, 'suffix' => '%'],
            'loyalty.min_redeem_points' => ['group' => 'loyalty', 'type' => 'int', 'min' => 0, 'max' => 100000, 'suffix' => 'pts'],
            'referral.referrer_points' => ['group' => 'loyalty', 'type' => 'int', 'min' => 0, 'max' => 100000, 'suffix' => 'pts'],
            'referral.referee_points' => ['group' => 'loyalty', 'type' => 'int', 'min' => 0, 'max' => 100000, 'suffix' => 'pts'],
            'loyalty.points_expire_months' => ['group' => 'loyalty', 'type' => 'int', 'min' => 0, 'max' => 120, 'suffix' => 'months'],
            'loyalty.tier_silver_points' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'suffix' => 'pts'],
            'loyalty.tier_gold_points' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'suffix' => 'pts'],
            'loyalty.tier_platinum_points' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'suffix' => 'pts'],
            'loyalty.tier_bronze_multiplier' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_silver_multiplier' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_gold_multiplier' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_platinum_multiplier' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_silver_free_deliveries' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 0, 'max' => 31],
            'loyalty.tier_gold_free_deliveries' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 0, 'max' => 31],
            'loyalty.tier_platinum_free_deliveries' => ['group' => 'loyalty_tiers', 'type' => 'int', 'min' => 0, 'max' => 31],
            'marketing.max_push_per_week' => ['group' => 'marketing', 'type' => 'int', 'min' => 0, 'max' => 14],
            'marketing.quiet_hours_start' => ['group' => 'marketing', 'type' => 'time'],
            'marketing.quiet_hours_end' => ['group' => 'marketing', 'type' => 'time'],
            'marketing.low_rating_coupon_percent' => ['group' => 'marketing', 'type' => 'int', 'min' => 0, 'max' => 100, 'suffix' => '%'],
            'marketing.low_rating_coupon_days' => ['group' => 'marketing', 'type' => 'int', 'min' => 1, 'max' => 365, 'suffix' => 'days'],
            'marketing.idle_capacity_percent' => ['group' => 'marketing', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => '%'],
            'marketing.idle_capacity_max_per_day' => ['group' => 'marketing', 'type' => 'int', 'min' => 0, 'max' => 10],
            'marketing.idle_capacity_max_recipients' => ['group' => 'marketing', 'type' => 'int', 'min' => 1, 'max' => 5000],
            'notifications.paid_whatsapp_order_updates' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.paid_whatsapp_manager_alerts' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.paid_whatsapp_daily_summary' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.paid_whatsapp_marketing' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.sla_alerts' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.sla_prep_grace_minutes' => ['group' => 'notifications', 'type' => 'int', 'min' => 0, 'max' => 120, 'suffix' => 'min'],
            'notifications.drive_thru_wait_alerts' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.drive_thru_wait_minutes' => ['group' => 'notifications', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'notifications.late_delivery_alerts' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.late_delivery_minutes' => ['group' => 'notifications', 'type' => 'int', 'min' => 1, 'max' => 240, 'suffix' => 'min'],
            'notifications.daily_summary' => ['group' => 'notifications', 'type' => 'bool'],
            'notifications.daily_summary_time' => ['group' => 'notifications', 'type' => 'time'],
            'notifications.device_prune_days' => ['group' => 'notifications', 'type' => 'int', 'min' => 7, 'max' => 365, 'suffix' => 'days'],
            'analytics.anomaly_alerts' => ['group' => 'analytics', 'type' => 'bool'],
            'analytics.anomaly_cooldown_minutes' => ['group' => 'analytics', 'type' => 'int', 'min' => 30, 'max' => 1440, 'suffix' => 'min'],
            'analytics.rejection_window_hours' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 24, 'suffix' => 'h'],
            'analytics.rejection_baseline_days' => ['group' => 'analytics', 'type' => 'int', 'min' => 3, 'max' => 60, 'suffix' => 'days'],
            'analytics.rejection_min_orders' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => 'orders'],
            'analytics.rejection_min_rate_percent' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => '%'],
            'analytics.rating_window_days' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 30, 'suffix' => 'days'],
            'analytics.rating_baseline_days' => ['group' => 'analytics', 'type' => 'int', 'min' => 7, 'max' => 180, 'suffix' => 'days'],
            'analytics.rating_min_count' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => 'ratings'],
            'analytics.driver_window_hours' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 48, 'suffix' => 'h'],
            'analytics.driver_delay_count' => ['group' => 'analytics', 'type' => 'int', 'min' => 1, 'max' => 20, 'suffix' => 'delays'],
            'analytics.driver_late_grace_minutes' => ['group' => 'analytics', 'type' => 'int', 'min' => 0, 'max' => 60, 'suffix' => 'min'],
            'analytics.driver_slow_pickup_minutes' => ['group' => 'analytics', 'type' => 'int', 'min' => 5, 'max' => 90, 'suffix' => 'min'],
            'reports.prep_tolerance_minutes' => ['group' => 'reports', 'type' => 'int', 'min' => 0, 'max' => 60, 'suffix' => 'min'],
            'reports.on_time_grace_minutes' => ['group' => 'reports', 'type' => 'int', 'min' => 0, 'max' => 30, 'suffix' => 'min'],
            'reports.repeat_window_days' => ['group' => 'reports', 'type' => 'int', 'min' => 7, 'max' => 90, 'suffix' => 'days'],
            'reports.cohort_months' => ['group' => 'reports', 'type' => 'int', 'min' => 1, 'max' => 12, 'suffix' => 'months'],
            'reports.weekly_enabled' => ['group' => 'reports', 'type' => 'bool'],
            'reports.weekly_time' => ['group' => 'reports', 'type' => 'time'],
            'reports.weekly_top_products' => ['group' => 'reports', 'type' => 'int', 'min' => 1, 'max' => 20, 'suffix' => 'products'],
            'reports.monthly_enabled' => ['group' => 'reports', 'type' => 'bool'],
            'reports.monthly_time' => ['group' => 'reports', 'type' => 'time'],
            'reports.attach_xlsx' => ['group' => 'reports', 'type' => 'bool'],
            'prep.v2_enabled' => ['group' => 'prep_time', 'type' => 'bool'],
            'prep.v2_window_days' => ['group' => 'prep_time', 'type' => 'int', 'min' => 14, 'max' => 180, 'suffix' => 'days'],
            'prep.v2_min_samples' => ['group' => 'prep_time', 'type' => 'int', 'min' => 30, 'max' => 5000, 'suffix' => 'orders'],
            'prep.v2_min_improvement_pct' => ['group' => 'prep_time', 'type' => 'int', 'min' => 0, 'max' => 50, 'suffix' => '%'],
        ];
    }
}
