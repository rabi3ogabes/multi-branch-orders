<?php

return [
    'tiers' => [
        'bronze' => 'Bronze',
        'silver' => 'Silver',
        'gold' => 'Gold',
        'platinum' => 'Platinum',
    ],

    'perks' => [
        'points' => 'Points on every order',
        'multiplier' => ':times× points on every order',
        'free_deliveries' => '{1} One free delivery every month|[2,*] :count free deliveries every month',
        'birthday' => 'A birthday gift every year',
        'birthday_multiplier' => ':times× birthday bonus',
    ],

    'coupon_types' => [
        'percent' => 'Percent off',
        'fixed' => 'Amount off',
        'free_delivery' => 'Free delivery',
        'bogo' => 'Buy one, get one free',
    ],

    // What a voucher gives, inside campaign copy ({offer}).
    'offers' => [
        'percent' => ':percent% off',
        'fixed' => ':amount off',
        'free_delivery' => 'free delivery',
        'bogo' => 'buy one, get one free',
    ],
];
