<?php

return [
    'push' => [
        'offer_title' => 'New delivery · :amount',
        'offer_body' => '{1} :branch · 1 order|[2,*] :branch · :count orders',
        'trip_withdrawn_title' => 'Trip reassigned',
        'trip_withdrawn_body' => 'This trip was given to another driver.',
        'trip_updated_title' => 'Your trip changed',
        'trip_updated_body' => 'Open the app to see the latest stops.',
    ],

    'errors' => [
        'wrong_app' => 'This is only available in the driver app.',
        'not_driver' => 'This account isn’t a driver account.',
        'no_profile' => 'Your driver profile isn’t set up yet. Please contact your dispatcher.',
        'inactive' => 'Your driver account is paused. Please contact your dispatcher.',
        'offer' => 'This offer is no longer available.',
        'status' => 'That isn’t possible right now.',
        'offline' => 'Go online first.',
        'offline_on_trip' => 'Finish your trip before going offline.',
        'arrive_first' => 'Confirm you’re at the restaurant first.',
        'not_ready' => 'Some orders aren’t ready yet.',
        'order_codes' => 'The order codes don’t match this trip.',
        'otp' => '{1} Wrong code. 1 try left.|[2,*] Wrong code. :left tries left.',
        'otp_locked' => '{1} Too many wrong codes. Try again in 1 minute.|[2,*] Too many wrong codes. Try again in :minutes minutes.',
        'code_required' => 'Ask the customer for their 4-digit delivery code.',
        'cash_required' => 'Enter the cash you collected.',
        'cash_not_allowed' => 'This order was paid by card: no cash to collect.',
        'photo_required' => 'Take a photo of the delivery.',
        'busy_elsewhere' => 'This driver is out on another delivery. Pick someone free or already collecting here.',
        'not_available' => 'This driver is offline right now.',
        'not_assignable' => 'This order can’t take a driver now.',
        'not_reporting' => 'This driver’s phone isn’t sending its location. Ask them to open the driver app, then try again.',
        'too_far_branch' => 'You’re :distance from the restaurant. Get within :radius to check in.',
        'too_far_customer' => 'You’re :distance from the customer. Get within :radius to mark arrived.',
        'location_unknown' => 'We can’t see where you are. Turn on location and try again.',
    ],
    'distance' => [
        'm' => ':n m',
        'km' => ':n km',
    ],
];
