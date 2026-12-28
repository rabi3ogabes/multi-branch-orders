<?php

return [
    'nav' => 'Message templates',
    'model' => 'message template',
    'models' => 'message templates',
    'create' => 'Reword a message',
    'subheading' => 'Your own wording for the order updates and team alerts, in English and Arabic. The same text goes out by push, e-mail, WhatsApp and SMS. Messages you have not reworded use Sufra’s wording.',
    'preview' => 'Preview',
    'restore' => 'Use Sufra’s wording',
    'restore_heading' => 'Go back to Sufra’s wording?',
    'restore_help' => 'Your wording for this message is removed, and the next one goes out in Sufra’s wording.',
    'unknown_placeholder' => 'This message has no :list. Use only the placeholders listed under the field.',

    'sections' => [
        'message' => 'Message',
        'wording' => 'Wording',
    ],

    'fields' => [
        'event' => 'Message',
        'event_help' => 'Each message can be reworded once; edit it from the list afterwards.',
        'audience' => 'Sent to',
        'active' => 'In use',
        'active_help' => 'Off: Sufra’s wording is sent until you switch it back on.',
        'updated_at' => 'Last changed',
        'placeholders' => 'Placeholders: :list. A line left empty uses Sufra’s wording.',
    ],

    'lines' => [
        'title' => 'Title',
        'body' => 'Message',
        'body_delivery' => 'Message for delivery orders',
        'body_pickup' => 'Message for pickup orders',
        'body_drive_thru' => 'Message for drive-thru orders',
    ],

    'audiences' => [
        'customer' => 'Customers',
        'manager' => 'Branch teams',
    ],

    'events' => [
        'order' => [
            'accepted' => 'Order confirmed',
            'on_the_way' => 'Order on its way',
            'arrived' => 'Driver at the door',
            'delivered' => 'Order delivered',
            'ready' => 'Ready for pickup',
            'ready_drive_thru' => 'Ready at the drive-thru',
            'cancelled' => 'Order cancelled',
            'failed' => 'Delivery failed',
            'rerouted' => 'Order moved to another branch',
        ],
        'manager' => [
            'unaccepted' => 'Order waiting to be accepted',
            'sla_breach' => 'Order running late',
            'car_waiting' => 'Car waiting at the window',
            'late_delivery' => 'Delivery running late',
            'low_rating' => 'Low rating',
            'summary' => 'Daily summary',
        ],
    ],

    'empty' => [
        'heading' => 'Every message uses Sufra’s wording',
        'description' => 'Reword an order update or a team alert to make it sound like your brand.',
    ],
];
