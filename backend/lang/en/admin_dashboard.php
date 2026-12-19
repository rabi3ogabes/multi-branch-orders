<?php

return [
    'title' => 'Dashboard',
    'greeting' => [
        'morning' => 'Good morning, :name',
        'afternoon' => 'Good afternoon, :name',
        'evening' => 'Good evening, :name',
    ],
    'scope' => '{1} :brands brand · 1 branch|[2,*] :brands brands · :branches branches',
    'links' => [
        'label' => 'Shortcuts',
        'control_tower' => 'Control tower',
        'drive_thru' => 'Drive-thru window',
        'reports' => 'Reports',
    ],
    'today' => [
        'heading' => 'Today',
        'orders' => 'Orders today',
        'orders_hint' => 'Last :days days in the line',
        'revenue' => 'Revenue today',
        'revenue_hint' => 'Without rejected or cancelled orders',
        'live' => 'Live orders',
        'live_hint' => ':late late · :waiting waiting to be accepted',
        'on_time' => 'Delivered on time',
        'on_time_hint' => 'Of :count delivered today',
        'accept' => 'Average time to accept',
        'accept_hint' => ':count accepted today',
        'drivers' => 'Drivers online',
        'drivers_hint' => ':busy on a trip now',
    ],
    'trend' => [
        'heading' => 'Orders',
        'description' => 'Placed each day, the last :days days',
        'orders' => 'Orders',
    ],
    'board' => [
        'heading' => 'Branches today',
        'description' => 'Best first, by revenue',
        'empty' => 'No branches to show yet.',
        'orders' => '{0} No orders|{1} 1 order|[2,*] :count orders',
        'live' => ':count live',
        'late' => ':count late',
        'status' => [
            'open' => 'Open',
            'busy' => 'Busy',
            'paused' => 'Paused',
            'closed' => 'Closed',
        ],
    ],
    'sec' => ':s s',
    'min_sec' => ':m min :s s',
];
