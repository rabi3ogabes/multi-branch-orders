<?php

/*
| Default copy of the automatic campaigns, by trigger (CampaignTrigger
| values). A campaign's own copy, when an admin writes one, replaces these.
|
| Placeholders are filled by the trigger: {name} first name, {brand},
| {branch}, {code} voucher code, {offer} what the voucher gives ("15% off",
| "free delivery"), {percent}, {amount}, {date} (dd/mm), {points},
| {minutes}, {referral_code}, {from_brand}, {order}.
|
| Variants: `reward` is used when the campaign hands out a voucher;
| win_back.steps.N per escalation step (plain: a step without an offer);
| moment.kinds.KIND per moment (kinds_reward when there is a voucher).
*/

return [

    'welcome' => [
        'title' => 'Welcome to the table, {name}',
        'body' => 'Thank you for your first order from {brand}. Share your code {referral_code} and you and a friend both earn points.',
        'reward' => [
            'title' => 'Welcome to the table, {name}',
            'body' => 'Thank you for your first order from {brand}. A gift for next time: {offer} with {code}, until {date}.',
        ],
    ],

    'abandoned_cart' => [
        'title' => 'Your {brand} cart is waiting',
        'body' => 'Everything you picked is still there. Finish your order in a tap.',
        'reward' => [
            'title' => 'Your {brand} cart is waiting',
            'body' => 'Finish your order now and enjoy {offer} with {code}. Valid until {date}.',
        ],
    ],

    'rating_request' => [
        'title' => 'How was {brand}?',
        'body' => 'Tell us how your order tasted. It takes five seconds and helps the kitchen.',
    ],

    'win_back' => [
        'title' => 'We saved you a seat, {name}',
        'body' => 'It has been a while. Here is {offer} at {brand} with {code}, until {date}.',
        'plain' => [
            'title' => 'We saved you a seat, {name}',
            'body' => 'It has been a while. {brand} has something good waiting for you.',
        ],
        'steps' => [
            1 => [
                'title' => 'We miss you, {name}',
                'body' => 'Your favourites at {brand} are a tap away. Enjoy {offer} with {code}, until {date}.',
            ],
            2 => [
                'title' => 'A little something to welcome you back',
                'body' => '{offer} on your next {brand} order with {code}. Valid until {date}.',
            ],
            3 => [
                'title' => 'Our best offer, just for you',
                'body' => 'Come back to {brand} with {offer}. Use {code} before {date}.',
            ],
        ],
    ],

    'birthday' => [
        'title' => 'Happy birthday, {name}',
        'body' => 'We added {points} points to your wallet. Have a delicious day.',
        'reward' => [
            'title' => 'Happy birthday, {name}',
            'body' => '{points} points are in your wallet, and {offer} is yours with {code} until {date}.',
        ],
        'treat' => [
            'title' => 'Happy birthday, {name}! A treat on us',
            'body' => 'Enjoy {offer} on your order with {code}, valid until {date}. Have a delicious day.',
        ],
        'wishes' => [
            'title' => 'Happy birthday, {name}',
            'body' => 'Wishing you a wonderful year ahead, from all of us.',
        ],
    ],

    'cross_brand' => [
        'title' => 'Have you tried {brand}?',
        'body' => 'Loved by people near you. Same account, same points as {from_brand}.',
        'reward' => [
            'title' => 'Have you tried {brand}?',
            'body' => 'Your first {brand} order comes with {offer}. Use {code} before {date}.',
        ],
    ],

    'points_expiring' => [
        'title' => '{points} points expire on {date}',
        'body' => 'Use them on your next order before they go. They take money off at checkout.',
    ],

    'idle_capacity' => [
        'title' => 'Fresh and fast from {brand}',
        'body' => 'Our kitchen is ready for you: {offer} for the next {minutes} minutes with {code}.',
    ],

    'moment' => [
        'title' => 'Something good from {brand}',
        'body' => 'Your favourites are a tap away.',
        'kinds' => [
            'lunch' => [
                'title' => 'Lunch, sorted',
                'body' => 'Hot from {brand}, at your door before your break ends.',
            ],
            'late_night' => [
                'title' => 'Still up?',
                'body' => '{brand} is still cooking. Treat yourself tonight.',
            ],
            'rainy' => [
                'title' => 'Rain outside, comfort inside',
                'body' => 'Stay in. {brand} will bring something warm to your door.',
            ],
        ],
        'kinds_reward' => [
            'lunch' => [
                'title' => 'Lunch, sorted',
                'body' => '{offer} on lunch from {brand} with {code}. Until {date}.',
            ],
            'late_night' => [
                'title' => 'Still up?',
                'body' => '{brand} is still cooking: {offer} tonight with {code}.',
            ],
            'rainy' => [
                'title' => 'Rain outside, comfort inside',
                'body' => 'Stay in with {offer} from {brand}. Code {code}, until {date}.',
            ],
        ],
    ],

];
