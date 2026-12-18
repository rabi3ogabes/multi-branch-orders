<?php

return [
    'updated' => 'Last updated :date',
    'contact_line' => 'Questions or requests: :email',
    'contact_in_app' => 'Questions or requests: message us on WhatsApp from the app, or ask any of our restaurants.',
    'nav' => [
        'privacy' => 'Privacy policy',
        'delete' => 'Delete your account',
    ],

    'privacy' => [
        'title' => 'Privacy policy',
        'lead' => ':operator runs :app: ordering from our restaurants for delivery or pickup, and the apps our restaurants and drivers use. This page explains what we collect, why, and the choices you have.',
        'sections' => [
            'collect' => [
                'heading' => 'What we collect',
                'items' => [
                    'Your phone number and name, to sign you in with a one-time code and to reach you about your order.',
                    'Delivery addresses and the location you choose on the map, to deliver your order and check the area is covered.',
                    'Your orders, ratings and comments, points and rewards.',
                    'Your app settings: language, notification choices, and a push token so we can notify your device.',
                    'WhatsApp messages you send us, when you contact us there.',
                    'For drivers: location while online or on a trip, and a photo of the delivery when the customer chose that proof.',
                    'For restaurant staff: email, name and the branches you work in.',
                ],
                'not' => 'We do not store card numbers: card payments are handled by our payment provider. We do not sell personal data, and we do not track you across other companies’ apps or websites.',
            ],
            'use' => [
                'heading' => 'How we use it',
                'items' => [
                    'To take, prepare, dispatch and deliver your orders, and to show you their live status.',
                    'To give you points, rewards and offers, but only the ones you agreed to: you can turn marketing off at any time in the app.',
                    'To keep the service safe: limits on sign-in attempts, fraud checks and fixing errors.',
                    'To improve the service, using totals and averages rather than individual profiles.',
                ],
            ],
            'share' => [
                'heading' => 'Who sees it',
                'items' => [
                    'The restaurant you order from sees your order, name and phone number.',
                    'The driver who delivers your order sees your name, phone number and delivery address, only for that trip.',
                    'Service providers who work for us: hosting, WhatsApp messaging (Meta), push notifications (Google Firebase), maps and payments. They may use the data only to provide their service to us.',
                    'Authorities, only when the law requires it.',
                ],
            ],
            'keep' => [
                'heading' => 'How long we keep it',
                'items' => [
                    'Your account data: until you delete your account.',
                    'Orders and invoices: as long as accounting and tax law requires, kept without your name and contact details once your account is deleted.',
                    'Driver location history: :location_days days.',
                    'Delivery photos: :photo_days days after delivery.',
                ],
            ],
            'rights' => [
                'heading' => 'Your choices',
                'items' => [
                    'Change your name, language and notifications in the app at any time.',
                    'Delete your account in the app (Account › Delete account), or follow the steps on our account deletion page.',
                    'Ask us for a copy of your data or to correct it, using the contact below.',
                ],
            ],
            'security' => [
                'heading' => 'Security',
                'body' => 'Data travels over encrypted connections. Free-text notes and addresses are encrypted in our database, access is limited to the people who need it, and every sign-in uses a one-time code.',
            ],
            'children' => [
                'heading' => 'Children',
                'body' => 'Our service is not meant for children under 13, and we do not knowingly collect their data.',
            ],
            'changes' => [
                'heading' => 'Changes',
                'body' => 'If we change this policy we will update the date above, and tell you in the app when the change matters.',
            ],
        ],
    ],

    'delete' => [
        'title' => 'Delete your account',
        'lead' => 'You can delete your :app account at any time. Here is how, and what happens next.',
        'how_heading' => 'In the app',
        'how' => [
            'Open the app and sign in with your phone number.',
            'Go to Account.',
            'Tap Delete account and confirm.',
        ],
        'no_app_heading' => 'Without the app',
        'no_app' => 'Send us a message from the phone number on your account and ask us to delete it. We will confirm within 7 days.',
        'what_heading' => 'What is deleted',
        'what' => [
            'Your name, phone number and email.',
            'Saved addresses, carts, devices and notification settings.',
            'Your points and rewards. They cannot be restored.',
        ],
        'kept_heading' => 'What we keep',
        'kept' => 'Past orders and invoices, without your name or contact details, as long as accounting and tax law requires.',
        'active' => 'If an order is still on its way, you can delete your account once it is delivered.',
    ],
];
