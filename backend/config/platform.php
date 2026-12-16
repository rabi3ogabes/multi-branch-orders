<?php

/*
|--------------------------------------------------------------------------
| Platform defaults
|--------------------------------------------------------------------------
|
| Last fallback for every cascading setting (branch → brand → company →
| global → here). Any value can be overridden per company, brand or branch
| from the admin panel without a deploy.
|
*/

return [

    'version' => env('APP_VERSION', '0.1.0'),

    'currency' => env('PLATFORM_CURRENCY', 'SAR'),

    'locales' => ['ar', 'en'],

    // Phone numbers without a country code are read as this country.
    'default_country_code' => env('PLATFORM_COUNTRY_CODE', '966'),

    'otp' => [
        // log (dev: writes the code to the log) | sms | whatsapp (later phases).
        'driver' => env('OTP_DRIVER', 'log'),
        'length' => 6,
        'ttl_seconds' => 300,
        'max_attempts' => 5,
        'resend_after_seconds' => 60,
        // Local/testing only: every code is this value, so demo users can sign
        // in without reading logs. Ignored in production.
        'fixed_code' => env('OTP_FIXED_CODE'),
    ],

    'defaults' => [

        'order' => [
            // Orders are accepted automatically unless a branch turns this off.
            'auto_accept' => false,
            // Seconds before an unaccepted order escalates (alarm → manager → reroute).
            'acceptance_timeout_seconds' => 60,
            'escalate_manager_after_seconds' => 120,
            'reroute_after_seconds' => 180,
            // Extra minutes added to ETAs when a branch is in busy mode.
            'busy_extra_minutes' => 15,
        ],

        'dispatch' => [
            'offer_timeout_seconds' => 30,
            'search_radius_km' => 5,
            'max_radius_km' => 12,
            'arrival_buffer_minutes' => 2,
            'max_orders_per_trip' => 3,
            'max_batch_detour_minutes' => 8,
        ],

        'marketing' => [
            'max_push_per_week' => 3,
            'quiet_hours_start' => '23:00',
            'quiet_hours_end' => '09:00',
        ],

    ],

];
