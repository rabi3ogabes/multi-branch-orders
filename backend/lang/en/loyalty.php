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

    // The rewards wallet: points swapped for a personal code.
    'rewards' => [
        'kind' => [
            'amount' => 'Amount off',
            'percent' => 'Percent off',
            'free_delivery' => 'Free delivery',
            'free_item' => 'A free dish',
        ],
        'admin' => [
            'nav' => 'Rewards',
            'model' => 'reward',
            'subheading' => 'What customers can swap their points for. Each swap gives a personal code that works once at checkout, and comes back if that order is cancelled.',
            'create' => 'New reward',
            'section_reward' => 'The reward',
            'section_limits' => 'Limits',
            'kind' => 'Gives',
            'name_en' => 'Name (English)',
            'name_ar' => 'Name (Arabic)',
            'description_en' => 'Short line (English)',
            'description_ar' => 'Short line (Arabic)',
            'points' => 'Price in points',
            'percent' => 'Percent off',
            'amount' => 'Amount off',
            'max_discount' => 'Discount at most',
            'product' => 'The free dish',
            'brand' => 'Brand',
            'every_brand' => 'Every brand',
            'min_subtotal' => 'Minimum order',
            'valid_days' => 'Code valid for',
            'days' => 'days',
            'stock' => 'How many in total',
            'per_customer' => 'Per customer',
            'unlimited' => 'Unlimited',
            'active' => 'On',
            'sort' => 'Order on the list',
            'claimed' => 'Claimed',
            'left' => 'Left',
            'helper_points' => 'Customers see what it costs next to their balance.',
            'helper_valid' => 'Counted from the day it is claimed. An unused code that expires does not give the points back.',
            'empty' => 'No rewards yet',
            'empty_body' => 'Add a few, from a small treat to a big one, so every balance has something to aim for.',
        ],
        'errors' => [
            'unavailable' => 'This reward is no longer available.',
            'sold_out' => 'This reward is all gone.',
            'limit' => 'You have already claimed this reward.',
            'points' => 'You need :points points for this reward.',
            'off' => 'Points are switched off for now.',
        ],
    ],
];
