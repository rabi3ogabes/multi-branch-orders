<?php

namespace App\Domain\Shared\Settings;

/**
 * The settings an admin may change, with labels and limits for the panel.
 * Defaults live in config/platform.php (`defaults`).
 */
final class SettingDefinitions
{
    /**
     * @return array<string, array{group: string, label: string, help: string, type: 'bool'|'int'|'time', min?: int, max?: int, suffix?: string}>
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

            'marketing.max_push_per_week' => ['group' => 'Marketing', 'label' => 'Marketing pushes per customer per week', 'help' => 'Order updates are never counted.', 'type' => 'int', 'min' => 0, 'max' => 14],
            'marketing.quiet_hours_start' => ['group' => 'Marketing', 'label' => 'Quiet hours start', 'help' => 'No marketing messages from this time…', 'type' => 'time'],
            'marketing.quiet_hours_end' => ['group' => 'Marketing', 'label' => 'Quiet hours end', 'help' => '…until this time (branch local time).', 'type' => 'time'],
        ];
    }
}
