<?php

// What the apps show when a request fails for a reason of its own (App\Http\ApiErrorMessage).
return [
    'signed_out' => 'Please sign in to continue.',
    'forbidden' => 'You don’t have access to this.',
    'not_found' => 'We couldn’t find this. It may have been removed.',
    'too_many' => 'Too many tries. Please try again later.',
    'too_many_wait' => '{1} Too many tries. Please try again in a second.|[2,*] Too many tries. Please try again in :count seconds.',
    'too_large' => 'This file is too big to send.',
    'server' => 'Something went wrong on our side. Please try again in a moment.',
    'maintenance' => 'We’re updating the app. Please try again in a few minutes.',
];
