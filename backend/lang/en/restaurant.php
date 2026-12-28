<?php

return [
    'push' => [
        'new_title' => 'New order #:code',
        'auto_accepted_title' => 'New order #:code · accepted automatically',
        'escalated_title' => 'Order #:code is still waiting',
        'cancelled_title' => 'Order #:code was cancelled',
        'arrived_title' => 'Car at the window · #:code',
        'start_title' => 'Start #:code · the car set off',
        'start_scheduled_title' => 'Start #:code · pickup at :time',
        'body' => '{1} :count item · :total|[2,*] :count items · :total',
    ],

    'errors' => [
        'wrong_app' => 'This is only available in the restaurant app.',
        'close_today_managers' => 'Only a branch manager can close the branch for today.',
        'not_on_menu' => 'This item isn’t on this branch’s menu.',
        'busy_minutes' => 'Choose 10, 20 or 30 extra minutes.',
        'pause_minutes' => 'Choose a pause of 15, 30 or 60 minutes.',
        'history_range' => 'Choose up to :days days at a time.',
    ],
];
