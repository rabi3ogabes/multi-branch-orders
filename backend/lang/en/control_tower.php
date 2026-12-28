<?php

return [
    'nav_group' => 'Analytics',
    'nav' => 'Control tower',
    'title' => 'Control tower',
    'subheading' => 'Every branch, driver and alert, live. Refreshes every 10 seconds.',
    'live' => 'Live',
    'updated' => 'Updated :time',

    'tiles' => [
        'active' => 'Orders now',
        'active_hint' => ':n placed today',
        'late' => 'Late',
        'late_hint' => 'Past the promised time',
        'unaccepted' => 'Unaccepted',
        'unaccepted_hint' => 'Waiting for “accept”',
        'drivers' => 'Drivers online',
        'drivers_hint' => ':busy on a trip',
        'accept' => 'Avg accept',
        'accept_hint' => ':n accepted today',
        'on_time' => 'On time',
        'on_time_hint' => ':n delivered today',
        'revenue' => 'Revenue today',
        'revenue_hint' => 'Excludes rejected and cancelled',
    ],

    'units' => [
        'seconds' => ':n s',
        'minutes_seconds' => ':m:s min',
    ],

    'map' => [
        'loading' => 'Loading map…',
        'status' => 'Status',
        'active' => 'Active orders',
        'late' => 'Late',
        'last_seen' => 'Last seen',
        'never' => 'never',
        'driver_available' => 'Driver available',
        'driver_busy' => 'Driver on a trip',
    ],

    'branch_status' => [
        'open' => 'Open',
        'busy' => 'Busy',
        'paused' => 'Paused',
        'closed' => 'Closed',
    ],

    'feed' => [
        'title' => 'Alerts',
        'acknowledge' => 'Acknowledge',
        'acknowledged_toast' => 'Alert acknowledged',
        'already_acknowledged' => 'Someone already acknowledged this alert',
        'acknowledged_by' => 'Seen by :name · :time',
        'show_acknowledged' => 'Show all',
        'hide_acknowledged' => 'Open only',
        'empty_title' => 'All clear',
        'empty_body' => 'No open alerts. New ones appear here the moment they happen.',
    ],

    'table' => [
        'title' => 'By brand and branch',
        'today_note' => 'Today in each branch’s local time',
        'brands' => 'Brands',
        'branches' => 'Branches',
        'brand' => 'Brand',
        'branch' => 'Branch',
        'active' => 'Now',
        'late' => 'Late',
        'unaccepted' => 'Unaccepted',
        'drivers_busy' => 'Drivers busy',
        'avg_accept' => 'Avg accept',
        'on_time' => 'On time',
        'orders_today' => 'Orders today',
        'revenue' => 'Revenue',
        'empty_title' => 'No branches yet',
        'empty_body' => 'Branches you manage will show here.',
    ],

    'kinds' => [
        'unaccepted' => 'Unaccepted',
        'sla_breach' => 'Kitchen late',
        'car_waiting' => 'Car kept waiting',
        'late_delivery' => 'Delivery late',
        'low_rating' => 'Low rating',
        'branch_paused' => 'Auto-paused',
        'rejection_spike' => 'Rejection spike',
        'rating_drop' => 'Rating drop',
        'driver_delays' => 'Driver delays',
        'queue_failures' => 'Background jobs failing',
        'scheduler_stale' => 'Scheduler stopped',
    ],

    'severity' => [
        'info' => 'Info',
        'warning' => 'Warning',
        'critical' => 'Critical',
    ],

    // Feed items and anomaly notifications. Placeholders come from meta.replace.
    'alerts' => [
        'unaccepted' => [
            'title' => 'Order #:code still not accepted',
            'body' => ':branch has left it waiting :minutes min.',
        ],
        'sla_breach' => [
            'title' => 'Order #:code is running late in the kitchen',
            'body' => ':branch is :minutes min past the predicted ready time.',
        ],
        'car_waiting' => [
            'title' => 'A car has waited :minutes min for order #:code',
            'body' => 'At :branch, the drive-thru window.',
        ],
        'late_delivery' => [
            'title' => 'Order #:code is late to the customer',
            'body' => 'From :branch, :minutes min past its promised time and not delivered.',
        ],
        'low_rating' => [
            'title' => 'Order #:code rated :stars★',
            'body' => ':branch · :comment',
        ],
        'branch_paused' => [
            'title' => ':branch paused itself',
            'body' => 'Overloaded with :load orders (capacity :capacity). New orders stop for :minutes min.',
        ],
        'rejection_spike' => [
            'title' => ':branch is losing orders',
            'body' => ':rate% of orders lost in the last :hours h (:lost of :orders), usual :baseline.',
        ],
        'rating_drop' => [
            'title' => ':branch rating dropped to :recent★',
            'body' => 'Food rating averaged :recent★ over :count ratings in the last :days days, down from :baseline★.',
        ],
        'driver_delays' => [
            'title' => ':driver keeps running late',
            'body' => ':count delays in the last :hours h: :late late deliveries, :slow slow pickups.',
        ],
        'queue_failures' => [
            'title' => ':count background jobs failed in :minutes min',
            'body' => 'Notifications or automations may not be going out. Check Failed jobs in the admin panel.',
        ],
        'scheduler_stale' => [
            'title' => 'The scheduler has not run for :minutes min',
            'body' => 'Order escalation, dispatch and alerts run on the scheduler. Check the server cron job.',
        ],
    ],

    'notify' => [
        'open_action' => 'Open the control tower',
    ],
];
