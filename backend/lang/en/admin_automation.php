<?php

return [
    'title' => 'Automation',
    'apply_to' => 'Apply to',
    'save' => 'Save changes',
    'reset' => 'Reset to inherited',
    'reset_confirm' => 'Remove every override at this level and inherit from the level above?',
    'saved' => 'Saved',
    'saved_body' => 'Changes apply to new orders straight away.',
    'reset_done' => 'Back to inherited values',
    'source' => [
        'here' => 'Set here',
        'default' => 'Platform default',
        'from' => 'From :level',
    ],
    'levels' => [
        'global' => 'global',
        'company' => 'company',
        'brand' => 'brand',
        'branch' => 'branch',
    ],
    'scopes' => [
        'company' => 'Whole company',
        'brand' => 'Brand · :name',
        'branch' => 'Branch · :brand › :name',
    ],

    'groups' => [
        'orders' => 'Orders',
        'delivery' => 'Delivery',
        'drivers' => 'Drivers',
        'driver_pay' => 'Driver pay',
        'loyalty' => 'Loyalty',
        'loyalty_tiers' => 'Loyalty tiers',
        'marketing' => 'Marketing',
        'notifications' => 'Notifications',
        'analytics' => 'Analytics',
        'reports' => 'Reports',
        'prep_time' => 'Prep time',
    ],
    'suffixes' => [
        'sec' => 'sec',
        'min' => 'min',
        '%' => '%',
        'km/h' => 'km/h',
        'km' => 'km',
        'm' => 'm',
        'pts' => 'pts',
        'months' => 'months',
        'days' => 'days',
        'h' => 'h',
        'orders' => 'orders',
        'ratings' => 'ratings',
        'delays' => 'delays',
        'products' => 'products',
    ],
    'settings' => [
        'order' => [
            'auto_accept' => [
                'label' => 'Accept orders automatically',
                'help' => 'New orders skip the accept step and go straight to the kitchen.',
            ],
            'acceptance_timeout_seconds' => [
                'label' => 'Ring the tablet for',
                'help' => 'How long an order waits for "accept" before escalating.',
            ],
            'escalate_manager_after_seconds' => [
                'label' => 'Call the manager after',
                'help' => 'Unaccepted orders alert the branch manager by push and WhatsApp.',
            ],
            'reroute_after_seconds' => [
                'label' => 'Reroute to another branch after',
                'help' => 'Still unaccepted: the order moves to the next branch that covers the address.',
            ],
            'busy_extra_minutes' => [
                'label' => 'Busy mode adds',
                'help' => 'Minutes added to every ETA while a branch is busy.',
            ],
            'queue_factor_minutes' => [
                'label' => 'Each order in the kitchen adds',
                'help' => 'Used to predict prep time while the kitchen is loaded.',
            ],
            'busy_at_percent' => [
                'label' => 'Go busy automatically at',
                'help' => 'Share of the branch capacity (max parallel orders) in the kitchen.',
            ],
            'pause_at_percent' => [
                'label' => 'Pause new orders at',
                'help' => 'Above this load the branch stops taking orders for a few minutes.',
            ],
            'overload_pause_minutes' => [
                'label' => 'Overload pause lasts',
                'help' => 'The branch reopens on its own after this.',
            ],
            'reroute_unaccepted' => [
                'label' => 'Reroute unaccepted orders',
                'help' => 'Off: unaccepted orders are cancelled with an apology voucher instead.',
            ],
            'apology_coupon_percent' => [
                'label' => 'Apology voucher',
                'help' => 'Discount sent when an order is cancelled because no branch accepted it. 0 sends none.',
            ],
        ],
        'delivery' => [
            'avg_speed_kmh' => [
                'label' => 'Average driving speed',
                'help' => 'Used for delivery ETAs.',
            ],
            'require_code' => [
                'label' => 'Delivery code (PIN)',
                'help' => 'The driver asks the customer for their 4-digit code before handing the order over. Turn it off and the driver simply confirms the handover; the customer is no longer shown a code.',
            ],
            'arrival_radius_m' => [
                'label' => 'Arrival distance',
                'help' => 'How close to the restaurant or the customer\'s pin the driver\'s phone must be to mark "arrived". 200–300 m suits most areas; GPS is less precise between tall buildings, so under 50 m only suits open streets. "Any distance" trusts the driver\'s tap.',
                'options' => [
                    0 => 'Any distance (no check)',
                ],
            ],
            'handoff_minutes' => [
                'label' => 'Handover time',
                'help' => 'Parking and handing the order over, added to every delivery ETA.',
            ],
        ],
        'dispatch' => [
            'offer_timeout_seconds' => [
                'label' => 'Driver has to answer within',
                'help' => 'Then the job is offered to the next driver.',
            ],
            'search_radius_km' => [
                'label' => 'Look for drivers within',
                'help' => 'First search ring around the branch.',
            ],
            'max_radius_km' => [
                'label' => 'Widen the search up to',
                'help' => 'The ring grows step by step to this distance.',
            ],
            'arrival_buffer_minutes' => [
                'label' => 'Driver arrives before food is ready by',
                'help' => 'Just-in-time dispatch aims for this margin.',
            ],
            'max_orders_per_trip' => [
                'label' => 'Orders per trip, at most',
                'help' => 'Batching joins orders going the same way.',
            ],
            'max_batch_detour_minutes' => [
                'label' => 'Extra detour allowed for batching',
                'help' => 'A batch never delays the first order by more than this.',
            ],
            'alert_after_minutes' => [
                'label' => 'Alert HQ when no driver after',
                'help' => 'A delivery still without a driver this long after it was due shows on the dispatcher map.',
            ],
            'radius_step_km' => [
                'label' => 'Widen the search by',
                'help' => 'Added to the search ring after every 3 declined or missed offers.',
            ],
            'reassign_offline_seconds' => [
                'label' => 'Reassign when a driver is silent for',
                'help' => 'No location from the driver app this long: the trip goes to another driver.',
            ],
            'reassign_stalled_minutes' => [
                'label' => 'Reassign when not heading to the branch for',
                'help' => 'A driver more than 1 km away who gets no closer this long loses the trip.',
            ],
            'reoffer_after_minutes' => [
                'label' => 'Offer again to a driver who missed it after',
                'help' => 'A driver who let the offer run out gets it again after this long. A driver who declined is not asked again.',
            ],
        ],
        'driver_pay' => [
            'base' => [
                'label' => 'Base pay per trip',
                'help' => 'In minor units (halalas): 500 = 5.00.',
            ],
            'per_km' => [
                'label' => 'Pay per km',
                'help' => 'In minor units, for the planned distance from the branch through every stop.',
            ],
            'per_extra_order' => [
                'label' => 'Pay per extra order in a batch',
                'help' => 'In minor units, for each order after the first.',
            ],
            'peak_bonus' => [
                'label' => 'Peak-hour bonus per trip',
                'help' => 'In minor units, added to trips accepted during peak hours.',
            ],
            'peak_hours' => [
                'label' => 'Peak hours',
                'help' => 'Hour ranges in the branch’s local time, e.g. 12-14,19-23.',
            ],
        ],
        'loyalty' => [
            'enabled' => [
                'label' => 'Loyalty points',
                'help' => 'Customers earn points on delivered orders and spend them at checkout.',
            ],
            'points_per_unit' => [
                'label' => 'Points per 1.00 spent',
                'help' => 'Earned on the subtotal when the order is delivered.',
            ],
            'point_value' => [
                'label' => 'Value of one point',
                'help' => 'In minor units (halalas): 5 means 100 points = 5.00.',
            ],
            'max_redeem_percent' => [
                'label' => 'Points may pay up to',
                'help' => 'Share of the order subtotal.',
            ],
            'min_redeem_points' => [
                'label' => 'Smallest redemption',
                'help' => 'Fewer points than this can’t be spent at once.',
            ],
            'points_expire_months' => [
                'label' => 'Points expire after',
                'help' => 'Unspent points go this many months after they were earned, oldest first. 0 keeps them forever.',
            ],
            'tier_silver_points' => [
                'label' => 'Silver from',
                'help' => 'Points the last 12 months of delivered orders earn at the base rate.',
            ],
            'tier_gold_points' => [
                'label' => 'Gold from',
                'help' => 'Same measure; at least the Silver threshold.',
            ],
            'tier_platinum_points' => [
                'label' => 'Platinum from',
                'help' => 'Same measure; at least the Gold threshold.',
            ],
            'tier_bronze_multiplier' => [
                'label' => 'Bronze points multiplier',
                'help' => 'Percent of the normal points on orders and the birthday gift: 100 = 1×.',
            ],
            'tier_silver_multiplier' => [
                'label' => 'Silver points multiplier',
                'help' => '125 = 1.25× points.',
            ],
            'tier_gold_multiplier' => [
                'label' => 'Gold points multiplier',
                'help' => '150 = 1.5× points.',
            ],
            'tier_platinum_multiplier' => [
                'label' => 'Platinum points multiplier',
                'help' => '200 = 2× points.',
            ],
            'tier_silver_free_deliveries' => [
                'label' => 'Silver free deliveries a month',
                'help' => 'Applied automatically at checkout.',
            ],
            'tier_gold_free_deliveries' => [
                'label' => 'Gold free deliveries a month',
                'help' => 'Applied automatically at checkout.',
            ],
            'tier_platinum_free_deliveries' => [
                'label' => 'Platinum free deliveries a month',
                'help' => 'Applied automatically at checkout.',
            ],
        ],
        'referral' => [
            'referrer_points' => [
                'label' => 'Referral reward (inviter)',
                'help' => 'Paid when the invited friend’s first order is delivered.',
            ],
            'referee_points' => [
                'label' => 'Welcome reward (invited friend)',
                'help' => 'Paid with that same first delivery.',
            ],
        ],
        'marketing' => [
            'max_push_per_week' => [
                'label' => 'Marketing pushes per customer per week',
                'help' => 'Order updates are never counted.',
            ],
            'quiet_hours_start' => [
                'label' => 'Quiet hours start',
                'help' => 'No marketing messages from this time…',
            ],
            'quiet_hours_end' => [
                'label' => 'Quiet hours end',
                'help' => '…until this time (branch local time).',
            ],
            'low_rating_coupon_percent' => [
                'label' => 'Apology voucher after a low rating',
                'help' => 'When the rating campaign has no reward of its own. 0 sends none.',
            ],
            'low_rating_coupon_days' => [
                'label' => 'Apology voucher valid for',
                'help' => 'Days after the rating.',
            ],
            'idle_capacity_percent' => [
                'label' => 'Quiet-kitchen flash offer',
                'help' => 'Discount when the idle-capacity campaign has no reward of its own.',
            ],
            'idle_capacity_max_per_day' => [
                'label' => 'Flash offers per branch per day',
                'help' => 'Quiet-kitchen offers one branch may send in a day. 0 turns them off.',
            ],
            'idle_capacity_max_recipients' => [
                'label' => 'Customers per flash offer or moment',
                'help' => 'Most recent customers first.',
            ],
        ],
        'notifications' => [
            'paid_whatsapp_order_updates' => [
                'label' => 'Paid WhatsApp for order updates',
                'help' => 'Outside the free 24-hour window, send order updates as a paid utility template. Off: those customers get push or e-mail instead.',
            ],
            'paid_whatsapp_manager_alerts' => [
                'label' => 'Paid WhatsApp for manager alerts',
                'help' => 'Unaccepted-order and late-order alerts may use a paid utility template when the manager has no open WhatsApp window.',
            ],
            'paid_whatsapp_daily_summary' => [
                'label' => 'Paid WhatsApp for the daily summary',
                'help' => 'The managers’ end-of-day numbers may use a paid template outside the window.',
            ],
            'paid_whatsapp_marketing' => [
                'label' => 'Paid WhatsApp for marketing',
                'help' => 'Marketing templates are always charged; only to customers who opted in to WhatsApp offers.',
            ],
            'sla_alerts' => [
                'label' => 'Alert managers about late orders',
                'help' => 'An accepted order still in the kitchen past its predicted ready time (plus the grace below) alerts the branch managers once.',
            ],
            'sla_prep_grace_minutes' => [
                'label' => 'Late-order grace',
                'help' => 'Minutes past the predicted ready time before an order counts as late.',
            ],
            'drive_thru_wait_alerts' => [
                'label' => 'Alert managers about cars kept waiting',
                'help' => 'A drive-thru car checked in at the window and still waiting for its order after the minutes below alerts the branch managers once.',
            ],
            'drive_thru_wait_minutes' => [
                'label' => 'Drive-thru window wait',
                'help' => 'Minutes a checked-in car may wait at the window before the managers hear about it.',
            ],
            'late_delivery_alerts' => [
                'label' => 'Alert managers about late deliveries',
                'help' => 'A delivery that left the kitchen and still isn’t with the customer after the minutes below alerts the branch managers once, even when the driver’s phone looks fine.',
            ],
            'late_delivery_minutes' => [
                'label' => 'Late-delivery wait',
                'help' => 'Minutes past the promised time before the managers hear about it.',
            ],
            'daily_summary' => [
                'label' => 'Daily summary to managers',
                'help' => 'Orders, revenue, average accept and prep times and cancellations, once a day.',
            ],
            'daily_summary_time' => [
                'label' => 'Send the daily summary at',
                'help' => 'Branch local time. From noon on it covers the same day; an earlier time sends a morning recap of yesterday.',
            ],
            'device_prune_days' => [
                'label' => 'Forget app installs unseen for',
                'help' => 'Phones that have not opened the app this long stop receiving pushes. Read per company (brand and branch values do not apply); at least 7 days.',
            ],
        ],
        'analytics' => [
            'anomaly_alerts' => [
                'label' => 'Anomaly alerts',
                'help' => 'Watch for rejection spikes, rating drops and drivers who keep running late, and alert the right managers.',
            ],
            'anomaly_cooldown_minutes' => [
                'label' => 'Repeat an anomaly alert at most every',
                'help' => 'The same branch or driver alerts once per kind in this window.',
            ],
            'rejection_window_hours' => [
                'label' => 'Rejection spike: look back',
                'help' => 'Recent period checked for orders the branch lost.',
            ],
            'rejection_baseline_days' => [
                'label' => 'Rejection spike: normal rate from the last',
                'help' => 'Days before the window used as the branch’s normal loss rate.',
            ],
            'rejection_min_orders' => [
                'label' => 'Rejection spike: minimum orders',
                'help' => 'Orders needed in the window (and the baseline) before a spike can fire.',
            ],
            'rejection_min_rate_percent' => [
                'label' => 'Rejection spike: never below',
                'help' => 'No alert while the loss rate is under this.',
            ],
            'rating_window_days' => [
                'label' => 'Rating drop: recent ratings from the last',
                'help' => 'Recent food ratings compared with the baseline.',
            ],
            'rating_baseline_days' => [
                'label' => 'Rating drop: baseline from the last',
                'help' => 'Days before the window used as the normal rating.',
            ],
            'rating_min_count' => [
                'label' => 'Rating drop: minimum ratings',
                'help' => 'Ratings needed in both the window and the baseline.',
            ],
            'driver_window_hours' => [
                'label' => 'Driver delays: look back',
                'help' => 'Period checked for a driver’s late deliveries and slow pickups.',
            ],
            'driver_delay_count' => [
                'label' => 'Driver delays before an alert',
                'help' => 'Late deliveries plus slow pickups needed.',
            ],
            'driver_late_grace_minutes' => [
                'label' => 'A delivery is late after',
                'help' => 'Minutes past the promised time.',
            ],
            'driver_slow_pickup_minutes' => [
                'label' => 'A pickup is slow after',
                'help' => 'Minutes from accepting a trip to reaching the branch.',
            ],
        ],
        'reports' => [
            'prep_tolerance_minutes' => [
                'label' => 'Prep estimate counts as right within',
                'help' => 'Orders ready within ± this of the prediction count as on estimate.',
            ],
            'on_time_grace_minutes' => [
                'label' => 'On-time grace',
                'help' => 'A delivery up to this late still counts as on time in reports.',
            ],
            'repeat_window_days' => [
                'label' => 'Repeat customer window',
                'help' => 'A new customer’s second delivered order within this counts as a repeat.',
            ],
            'cohort_months' => [
                'label' => 'Cohort table months',
                'help' => 'Months-since columns in the retention table.',
            ],
            'weekly_enabled' => [
                'label' => 'Weekly report to brand managers',
                'help' => 'Every Monday, last week’s report with an Excel file.',
            ],
            'weekly_time' => [
                'label' => 'Send the weekly report at',
                'help' => 'Monday, brand local time.',
            ],
            'weekly_top_products' => [
                'label' => 'Top products in the weekly report',
                'help' => '',
            ],
            'monthly_enabled' => [
                'label' => 'Monthly report to HQ',
                'help' => 'On the 1st, last month’s report with an Excel file.',
            ],
            'monthly_time' => [
                'label' => 'Send the monthly report at',
                'help' => 'The 1st of the month, company local time.',
            ],
            'attach_xlsx' => [
                'label' => 'Attach the Excel file',
                'help' => 'Attach the report workbook to report e-mails.',
            ],
        ],
        'prep' => [
            'v2_enabled' => [
                'label' => 'Learned prep-time model',
                'help' => 'Use each branch’s learned model where it has proven better than the standard estimate. Off: everyone uses the standard estimate.',
            ],
            'v2_window_days' => [
                'label' => 'Learn from the last',
                'help' => 'Days of finished orders the nightly training uses.',
            ],
            'v2_min_samples' => [
                'label' => 'Minimum orders before it takes over',
                'help' => 'Below this a branch stays on the standard estimate.',
            ],
            'v2_min_improvement_pct' => [
                'label' => 'Must beat the standard estimate by',
                'help' => 'The learned model’s average error must be at least this much lower.',
            ],
        ],
    ],
];
