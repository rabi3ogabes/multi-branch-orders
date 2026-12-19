<?php

namespace App\Domain\Shared\Settings;

/**
 * The settings an admin may change, with labels and limits for the panel.
 * Defaults live in config/platform.php (`defaults`).
 */
final class SettingDefinitions
{
    /**
     * @return array<string, array{group: string, label: string, help: string, type: 'bool'|'int'|'time'|'string', min?: int, max?: int, suffix?: string}>
     */
    public static function all(): array
    {
        return [
            'order.auto_accept' => ['group' => 'Orders', 'label' => 'Accept orders automatically', 'help' => 'New orders skip the accept step and go straight to the kitchen.', 'type' => 'bool'],
            'order.acceptance_timeout_seconds' => ['group' => 'Orders', 'label' => 'Ring the tablet for', 'help' => 'How long an order waits for "accept" before escalating.', 'type' => 'int', 'min' => 15, 'max' => 600, 'suffix' => 'sec'],
            'order.escalate_manager_after_seconds' => ['group' => 'Orders', 'label' => 'Call the manager after', 'help' => 'Unaccepted orders alert the branch manager by push and WhatsApp.', 'type' => 'int', 'min' => 30, 'max' => 900, 'suffix' => 'sec'],
            'order.reroute_after_seconds' => ['group' => 'Orders', 'label' => 'Reroute to another branch after', 'help' => 'Still unaccepted: the order moves to the next branch that covers the address.', 'type' => 'int', 'min' => 60, 'max' => 1800, 'suffix' => 'sec'],
            'order.busy_extra_minutes' => ['group' => 'Orders', 'label' => 'Busy mode adds', 'help' => 'Minutes added to every ETA while a branch is busy.', 'type' => 'int', 'min' => 0, 'max' => 120, 'suffix' => 'min'],

            'order.queue_factor_minutes' => ['group' => 'Orders', 'label' => 'Each order in the kitchen adds', 'help' => 'Used to predict prep time while the kitchen is loaded.', 'type' => 'int', 'min' => 0, 'max' => 15, 'suffix' => 'min'],
            'order.busy_at_percent' => ['group' => 'Orders', 'label' => 'Go busy automatically at', 'help' => 'Share of the branch capacity (max parallel orders) in the kitchen.', 'type' => 'int', 'min' => 50, 'max' => 300, 'suffix' => '%'],
            'order.pause_at_percent' => ['group' => 'Orders', 'label' => 'Pause new orders at', 'help' => 'Above this load the branch stops taking orders for a few minutes.', 'type' => 'int', 'min' => 100, 'max' => 400, 'suffix' => '%'],
            'order.overload_pause_minutes' => ['group' => 'Orders', 'label' => 'Overload pause lasts', 'help' => 'The branch reopens on its own after this.', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'order.reroute_unaccepted' => ['group' => 'Orders', 'label' => 'Reroute unaccepted orders', 'help' => 'Off: unaccepted orders are cancelled with an apology voucher instead.', 'type' => 'bool'],
            'order.apology_coupon_percent' => ['group' => 'Orders', 'label' => 'Apology voucher', 'help' => 'Discount sent when an order is cancelled because no branch accepted it. 0 sends none.', 'type' => 'int', 'min' => 0, 'max' => 100, 'suffix' => '%'],
            'delivery.avg_speed_kmh' => ['group' => 'Delivery', 'label' => 'Average driving speed', 'help' => 'Used for delivery ETAs.', 'type' => 'int', 'min' => 5, 'max' => 80, 'suffix' => 'km/h'],
            'delivery.handoff_minutes' => ['group' => 'Delivery', 'label' => 'Handover time', 'help' => 'Parking and handing the order over, added to every delivery ETA.', 'type' => 'int', 'min' => 0, 'max' => 20, 'suffix' => 'min'],

            'dispatch.offer_timeout_seconds' => ['group' => 'Drivers', 'label' => 'Driver has to answer within', 'help' => 'Then the job is offered to the next driver.', 'type' => 'int', 'min' => 10, 'max' => 120, 'suffix' => 'sec'],
            'dispatch.search_radius_km' => ['group' => 'Drivers', 'label' => 'Look for drivers within', 'help' => 'First search ring around the branch.', 'type' => 'int', 'min' => 1, 'max' => 30, 'suffix' => 'km'],
            'dispatch.max_radius_km' => ['group' => 'Drivers', 'label' => 'Widen the search up to', 'help' => 'The ring grows step by step to this distance.', 'type' => 'int', 'min' => 1, 'max' => 50, 'suffix' => 'km'],
            'dispatch.arrival_buffer_minutes' => ['group' => 'Drivers', 'label' => 'Driver arrives before food is ready by', 'help' => 'Just-in-time dispatch aims for this margin.', 'type' => 'int', 'min' => 0, 'max' => 15, 'suffix' => 'min'],
            'dispatch.max_orders_per_trip' => ['group' => 'Drivers', 'label' => 'Orders per trip, at most', 'help' => 'Batching joins orders going the same way.', 'type' => 'int', 'min' => 1, 'max' => 5],
            'dispatch.max_batch_detour_minutes' => ['group' => 'Drivers', 'label' => 'Extra detour allowed for batching', 'help' => 'A batch never delays the first order by more than this.', 'type' => 'int', 'min' => 0, 'max' => 20, 'suffix' => 'min'],
            'dispatch.alert_after_minutes' => ['group' => 'Drivers', 'label' => 'Alert HQ when no driver after', 'help' => 'A delivery still without a driver this long after it was due shows on the dispatcher map.', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'dispatch.radius_step_km' => ['group' => 'Drivers', 'label' => 'Widen the search by', 'help' => 'Added to the search ring after every 3 declined or missed offers.', 'type' => 'int', 'min' => 1, 'max' => 10, 'suffix' => 'km'],
            'dispatch.reassign_offline_seconds' => ['group' => 'Drivers', 'label' => 'Reassign when a driver is silent for', 'help' => 'No location from the driver app this long: the trip goes to another driver.', 'type' => 'int', 'min' => 30, 'max' => 900, 'suffix' => 'sec'],
            'dispatch.reassign_stalled_minutes' => ['group' => 'Drivers', 'label' => 'Reassign when not heading to the branch for', 'help' => 'A driver more than 1 km away who gets no closer this long loses the trip.', 'type' => 'int', 'min' => 1, 'max' => 30, 'suffix' => 'min'],

            'driver_pay.base' => ['group' => 'Driver pay', 'label' => 'Base pay per trip', 'help' => 'In minor units (halalas): 500 = 5.00.', 'type' => 'int', 'min' => 0, 'max' => 100000],
            'driver_pay.per_km' => ['group' => 'Driver pay', 'label' => 'Pay per km', 'help' => 'In minor units, for the planned distance from the branch through every stop.', 'type' => 'int', 'min' => 0, 'max' => 10000],
            'driver_pay.per_extra_order' => ['group' => 'Driver pay', 'label' => 'Pay per extra order in a batch', 'help' => 'In minor units, for each order after the first.', 'type' => 'int', 'min' => 0, 'max' => 10000],
            'driver_pay.peak_bonus' => ['group' => 'Driver pay', 'label' => 'Peak-hour bonus per trip', 'help' => 'In minor units, added to trips accepted during peak hours.', 'type' => 'int', 'min' => 0, 'max' => 100000],
            'driver_pay.peak_hours' => ['group' => 'Driver pay', 'label' => 'Peak hours', 'help' => 'Hour ranges in the branch’s local time, e.g. 12-14,19-23.', 'type' => 'string'],

            'loyalty.enabled' => ['group' => 'Loyalty', 'label' => 'Loyalty points', 'help' => 'Customers earn points on delivered orders and spend them at checkout.', 'type' => 'bool'],
            'loyalty.points_per_unit' => ['group' => 'Loyalty', 'label' => 'Points per 1.00 spent', 'help' => 'Earned on the subtotal when the order is delivered.', 'type' => 'int', 'min' => 0, 'max' => 100],
            'loyalty.point_value' => ['group' => 'Loyalty', 'label' => 'Value of one point', 'help' => 'In minor units (halalas): 5 means 100 points = 5.00.', 'type' => 'int', 'min' => 1, 'max' => 1000],
            'loyalty.max_redeem_percent' => ['group' => 'Loyalty', 'label' => 'Points may pay up to', 'help' => 'Share of the order subtotal.', 'type' => 'int', 'min' => 0, 'max' => 100, 'suffix' => '%'],
            'loyalty.min_redeem_points' => ['group' => 'Loyalty', 'label' => 'Smallest redemption', 'help' => 'Fewer points than this can’t be spent at once.', 'type' => 'int', 'min' => 0, 'max' => 100000, 'suffix' => 'pts'],
            'referral.referrer_points' => ['group' => 'Loyalty', 'label' => 'Referral reward (inviter)', 'help' => 'Paid when the invited friend’s first order is delivered.', 'type' => 'int', 'min' => 0, 'max' => 100000, 'suffix' => 'pts'],
            'referral.referee_points' => ['group' => 'Loyalty', 'label' => 'Welcome reward (invited friend)', 'help' => 'Paid with that same first delivery.', 'type' => 'int', 'min' => 0, 'max' => 100000, 'suffix' => 'pts'],
            'loyalty.points_expire_months' => ['group' => 'Loyalty', 'label' => 'Points expire after', 'help' => 'Unspent points go this many months after they were earned, oldest first. 0 keeps them forever.', 'type' => 'int', 'min' => 0, 'max' => 120, 'suffix' => 'months'],
            'loyalty.tier_silver_points' => ['group' => 'Loyalty tiers', 'label' => 'Silver from', 'help' => 'Points the last 12 months of delivered orders earn at the base rate.', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'suffix' => 'pts'],
            'loyalty.tier_gold_points' => ['group' => 'Loyalty tiers', 'label' => 'Gold from', 'help' => 'Same measure; at least the Silver threshold.', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'suffix' => 'pts'],
            'loyalty.tier_platinum_points' => ['group' => 'Loyalty tiers', 'label' => 'Platinum from', 'help' => 'Same measure; at least the Gold threshold.', 'type' => 'int', 'min' => 1, 'max' => 1000000, 'suffix' => 'pts'],
            'loyalty.tier_bronze_multiplier' => ['group' => 'Loyalty tiers', 'label' => 'Bronze points multiplier', 'help' => 'Percent of the normal points on orders and the birthday gift: 100 = 1×.', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_silver_multiplier' => ['group' => 'Loyalty tiers', 'label' => 'Silver points multiplier', 'help' => '125 = 1.25× points.', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_gold_multiplier' => ['group' => 'Loyalty tiers', 'label' => 'Gold points multiplier', 'help' => '150 = 1.5× points.', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_platinum_multiplier' => ['group' => 'Loyalty tiers', 'label' => 'Platinum points multiplier', 'help' => '200 = 2× points.', 'type' => 'int', 'min' => 100, 'max' => 1000, 'suffix' => '%'],
            'loyalty.tier_silver_free_deliveries' => ['group' => 'Loyalty tiers', 'label' => 'Silver free deliveries a month', 'help' => 'Applied automatically at checkout.', 'type' => 'int', 'min' => 0, 'max' => 31],
            'loyalty.tier_gold_free_deliveries' => ['group' => 'Loyalty tiers', 'label' => 'Gold free deliveries a month', 'help' => 'Applied automatically at checkout.', 'type' => 'int', 'min' => 0, 'max' => 31],
            'loyalty.tier_platinum_free_deliveries' => ['group' => 'Loyalty tiers', 'label' => 'Platinum free deliveries a month', 'help' => 'Applied automatically at checkout.', 'type' => 'int', 'min' => 0, 'max' => 31],

            'marketing.max_push_per_week' => ['group' => 'Marketing', 'label' => 'Marketing pushes per customer per week', 'help' => 'Order updates are never counted.', 'type' => 'int', 'min' => 0, 'max' => 14],
            'marketing.quiet_hours_start' => ['group' => 'Marketing', 'label' => 'Quiet hours start', 'help' => 'No marketing messages from this time…', 'type' => 'time'],
            'marketing.quiet_hours_end' => ['group' => 'Marketing', 'label' => 'Quiet hours end', 'help' => '…until this time (branch local time).', 'type' => 'time'],
            'marketing.low_rating_coupon_percent' => ['group' => 'Marketing', 'label' => 'Apology voucher after a low rating', 'help' => 'When the rating campaign has no reward of its own. 0 sends none.', 'type' => 'int', 'min' => 0, 'max' => 100, 'suffix' => '%'],
            'marketing.low_rating_coupon_days' => ['group' => 'Marketing', 'label' => 'Apology voucher valid for', 'help' => 'Days after the rating.', 'type' => 'int', 'min' => 1, 'max' => 365, 'suffix' => 'days'],
            'marketing.idle_capacity_percent' => ['group' => 'Marketing', 'label' => 'Quiet-kitchen flash offer', 'help' => 'Discount when the idle-capacity campaign has no reward of its own.', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => '%'],
            'marketing.idle_capacity_max_per_day' => ['group' => 'Marketing', 'label' => 'Flash offers per branch per day', 'help' => 'Quiet-kitchen offers one branch may send in a day. 0 turns them off.', 'type' => 'int', 'min' => 0, 'max' => 10],
            'marketing.idle_capacity_max_recipients' => ['group' => 'Marketing', 'label' => 'Customers per flash offer or moment', 'help' => 'Most recent customers first.', 'type' => 'int', 'min' => 1, 'max' => 5000],

            'notifications.paid_whatsapp_order_updates' => ['group' => 'Notifications', 'label' => 'Paid WhatsApp for order updates', 'help' => 'Outside the free 24-hour window, send order updates as a paid utility template. Off: those customers get push or e-mail instead.', 'type' => 'bool'],
            'notifications.paid_whatsapp_manager_alerts' => ['group' => 'Notifications', 'label' => 'Paid WhatsApp for manager alerts', 'help' => 'Unaccepted-order and late-order alerts may use a paid utility template when the manager has no open WhatsApp window.', 'type' => 'bool'],
            'notifications.paid_whatsapp_daily_summary' => ['group' => 'Notifications', 'label' => 'Paid WhatsApp for the daily summary', 'help' => 'The managers’ end-of-day numbers may use a paid template outside the window.', 'type' => 'bool'],
            'notifications.paid_whatsapp_marketing' => ['group' => 'Notifications', 'label' => 'Paid WhatsApp for marketing', 'help' => 'Marketing templates are always charged; only to customers who opted in to WhatsApp offers.', 'type' => 'bool'],
            'notifications.sla_alerts' => ['group' => 'Notifications', 'label' => 'Alert managers about late orders', 'help' => 'An accepted order still in the kitchen past its predicted ready time (plus the grace below) alerts the branch managers once.', 'type' => 'bool'],
            'notifications.sla_prep_grace_minutes' => ['group' => 'Notifications', 'label' => 'Late-order grace', 'help' => 'Minutes past the predicted ready time before an order counts as late.', 'type' => 'int', 'min' => 0, 'max' => 120, 'suffix' => 'min'],
            'notifications.drive_thru_wait_alerts' => ['group' => 'Notifications', 'label' => 'Alert managers about cars kept waiting', 'help' => 'A drive-thru car checked in at the window and still waiting for its order after the minutes below alerts the branch managers once.', 'type' => 'bool'],
            'notifications.drive_thru_wait_minutes' => ['group' => 'Notifications', 'label' => 'Drive-thru window wait', 'help' => 'Minutes a checked-in car may wait at the window before the managers hear about it.', 'type' => 'int', 'min' => 1, 'max' => 60, 'suffix' => 'min'],
            'notifications.daily_summary' => ['group' => 'Notifications', 'label' => 'Daily summary to managers', 'help' => 'Orders, revenue, average accept and prep times and cancellations, once a day.', 'type' => 'bool'],
            'notifications.daily_summary_time' => ['group' => 'Notifications', 'label' => 'Send the daily summary at', 'help' => 'Branch local time. From noon on it covers the same day; an earlier time sends a morning recap of yesterday.', 'type' => 'time'],
            'notifications.device_prune_days' => ['group' => 'Notifications', 'label' => 'Forget app installs unseen for', 'help' => 'Phones that have not opened the app this long stop receiving pushes. Read per company (brand and branch values do not apply); at least 7 days.', 'type' => 'int', 'min' => 7, 'max' => 365, 'suffix' => 'days'],
            'analytics.anomaly_alerts' => ['group' => 'Analytics', 'label' => 'Anomaly alerts', 'help' => 'Watch for rejection spikes, rating drops and drivers who keep running late, and alert the right managers.', 'type' => 'bool'],
            'analytics.anomaly_cooldown_minutes' => ['group' => 'Analytics', 'label' => 'Repeat an anomaly alert at most every', 'help' => 'The same branch or driver alerts once per kind in this window.', 'type' => 'int', 'min' => 30, 'max' => 1440, 'suffix' => 'min'],
            'analytics.rejection_window_hours' => ['group' => 'Analytics', 'label' => 'Rejection spike: look back', 'help' => 'Recent period checked for orders the branch lost.', 'type' => 'int', 'min' => 1, 'max' => 24, 'suffix' => 'h'],
            'analytics.rejection_baseline_days' => ['group' => 'Analytics', 'label' => 'Rejection spike: normal rate from the last', 'help' => 'Days before the window used as the branch’s normal loss rate.', 'type' => 'int', 'min' => 3, 'max' => 60, 'suffix' => 'days'],
            'analytics.rejection_min_orders' => ['group' => 'Analytics', 'label' => 'Rejection spike: minimum orders', 'help' => 'Orders needed in the window (and the baseline) before a spike can fire.', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => 'orders'],
            'analytics.rejection_min_rate_percent' => ['group' => 'Analytics', 'label' => 'Rejection spike: never below', 'help' => 'No alert while the loss rate is under this.', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => '%'],
            'analytics.rating_window_days' => ['group' => 'Analytics', 'label' => 'Rating drop: recent ratings from the last', 'help' => 'Recent food ratings compared with the baseline.', 'type' => 'int', 'min' => 1, 'max' => 30, 'suffix' => 'days'],
            'analytics.rating_baseline_days' => ['group' => 'Analytics', 'label' => 'Rating drop: baseline from the last', 'help' => 'Days before the window used as the normal rating.', 'type' => 'int', 'min' => 7, 'max' => 180, 'suffix' => 'days'],
            'analytics.rating_min_count' => ['group' => 'Analytics', 'label' => 'Rating drop: minimum ratings', 'help' => 'Ratings needed in both the window and the baseline.', 'type' => 'int', 'min' => 1, 'max' => 100, 'suffix' => 'ratings'],
            'analytics.driver_window_hours' => ['group' => 'Analytics', 'label' => 'Driver delays: look back', 'help' => 'Period checked for a driver’s late deliveries and slow pickups.', 'type' => 'int', 'min' => 1, 'max' => 48, 'suffix' => 'h'],
            'analytics.driver_delay_count' => ['group' => 'Analytics', 'label' => 'Driver delays before an alert', 'help' => 'Late deliveries plus slow pickups needed.', 'type' => 'int', 'min' => 1, 'max' => 20, 'suffix' => 'delays'],
            'analytics.driver_late_grace_minutes' => ['group' => 'Analytics', 'label' => 'A delivery is late after', 'help' => 'Minutes past the promised time.', 'type' => 'int', 'min' => 0, 'max' => 60, 'suffix' => 'min'],
            'analytics.driver_slow_pickup_minutes' => ['group' => 'Analytics', 'label' => 'A pickup is slow after', 'help' => 'Minutes from accepting a trip to reaching the branch.', 'type' => 'int', 'min' => 5, 'max' => 90, 'suffix' => 'min'],

            'reports.prep_tolerance_minutes' => ['group' => 'Reports', 'label' => 'Prep estimate counts as right within', 'help' => 'Orders ready within ± this of the prediction count as on estimate.', 'type' => 'int', 'min' => 0, 'max' => 60, 'suffix' => 'min'],
            'reports.on_time_grace_minutes' => ['group' => 'Reports', 'label' => 'On-time grace', 'help' => 'A delivery up to this late still counts as on time in reports.', 'type' => 'int', 'min' => 0, 'max' => 30, 'suffix' => 'min'],
            'reports.repeat_window_days' => ['group' => 'Reports', 'label' => 'Repeat customer window', 'help' => 'A new customer’s second delivered order within this counts as a repeat.', 'type' => 'int', 'min' => 7, 'max' => 90, 'suffix' => 'days'],
            'reports.cohort_months' => ['group' => 'Reports', 'label' => 'Cohort table months', 'help' => 'Months-since columns in the retention table.', 'type' => 'int', 'min' => 1, 'max' => 12, 'suffix' => 'months'],
            'reports.weekly_enabled' => ['group' => 'Reports', 'label' => 'Weekly report to brand managers', 'help' => 'Every Monday, last week’s report with an Excel file.', 'type' => 'bool'],
            'reports.weekly_time' => ['group' => 'Reports', 'label' => 'Send the weekly report at', 'help' => 'Monday, brand local time.', 'type' => 'time'],
            'reports.weekly_top_products' => ['group' => 'Reports', 'label' => 'Top products in the weekly report', 'help' => '', 'type' => 'int', 'min' => 1, 'max' => 20, 'suffix' => 'products'],
            'reports.monthly_enabled' => ['group' => 'Reports', 'label' => 'Monthly report to HQ', 'help' => 'On the 1st, last month’s report with an Excel file.', 'type' => 'bool'],
            'reports.monthly_time' => ['group' => 'Reports', 'label' => 'Send the monthly report at', 'help' => 'The 1st of the month, company local time.', 'type' => 'time'],
            'reports.attach_xlsx' => ['group' => 'Reports', 'label' => 'Attach the Excel file', 'help' => 'Attach the report workbook to report e-mails.', 'type' => 'bool'],

            'prep.v2_enabled' => ['group' => 'Prep time', 'label' => 'Learned prep-time model', 'help' => 'Use each branch’s learned model where it has proven better than the standard estimate. Off: everyone uses the standard estimate.', 'type' => 'bool'],
            'prep.v2_window_days' => ['group' => 'Prep time', 'label' => 'Learn from the last', 'help' => 'Days of finished orders the nightly training uses.', 'type' => 'int', 'min' => 14, 'max' => 180, 'suffix' => 'days'],
            'prep.v2_min_samples' => ['group' => 'Prep time', 'label' => 'Minimum orders before it takes over', 'help' => 'Below this a branch stays on the standard estimate.', 'type' => 'int', 'min' => 30, 'max' => 5000, 'suffix' => 'orders'],
            'prep.v2_min_improvement_pct' => ['group' => 'Prep time', 'label' => 'Must beat the standard estimate by', 'help' => 'The learned model’s average error must be at least this much lower.', 'type' => 'int', 'min' => 0, 'max' => 50, 'suffix' => '%'],
        ];
    }
}
