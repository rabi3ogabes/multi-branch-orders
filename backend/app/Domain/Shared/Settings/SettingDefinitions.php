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
