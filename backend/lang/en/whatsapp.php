<?php

/*
 * Customer-facing WhatsApp replies. Keep the limits: button labels 20 characters,
 * list section titles 24, footers 60.
 */
return [
    'prefill' => 'Hi! I’d like to order',

    'menu' => [
        'hello' => 'Welcome!',
        'hello_named' => 'Welcome, :name!',
        'body' => 'Which restaurant are you craving today? Pick one and we’ll send your ordering link.',
        'footer' => 'Reply STOP to turn off WhatsApp messages',
        'button' => 'Choose a restaurant',
        'section' => 'Our restaurants',
    ],

    'link' => [
        'body' => 'Your :brand order starts here. Tap below to open the menu, already signed in. The link works once, for :minutes minutes.',
        'body_any' => 'Your order starts here. Tap below to open our restaurants, already signed in. The link works once, for :minutes minutes.',
        'button' => 'Start my order',
        'footer' => 'Personal link: please don’t share it',
        'gone' => 'This WhatsApp link has expired or was already used. Say Hi on WhatsApp for a new one.',
    ],

    'closed' => 'We’re not taking orders on WhatsApp right now. Please check back soon.',
    'opt_out' => 'Done. You won’t get WhatsApp messages from us anymore. Reply START any time to turn them back on.',
    'opt_in' => 'Welcome back! WhatsApp messages are on again. Say Hi whenever you’re hungry.',
];
