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

    'payments' => [
        // Card gateway: sandbox (local/testing, approves every card) or null to
        // offer cash only. A real local gateway plugs in behind PaymentGateway.
        'card_driver' => env('PAYMENT_CARD_DRIVER', 'sandbox'),
    ],

    'push' => [
        // log (dev/test: writes each message to the log) | fcm (Firebase HTTP v1).
        'driver' => env('PUSH_DRIVER', 'log'),
        'fcm' => [
            'project_id' => env('FCM_PROJECT_ID'),
            // Path to the Firebase service-account JSON (never commit it).
            'credentials' => env('FCM_CREDENTIALS'),
        ],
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
            // Prep-time v1: minutes added per order already in the kitchen.
            'queue_factor_minutes' => 2,
            // Self-throttling, as a share of the branch's max parallel orders:
            // at 100% the branch goes busy (longer ETAs); at 150% it pauses.
            'busy_at_percent' => 100,
            'pause_at_percent' => 150,
            'overload_pause_minutes' => 10,
            // When nobody accepts in time: try the next branch, otherwise
            // cancel with an apology voucher (0 = no voucher).
            'reroute_unaccepted' => true,
            'apology_coupon_percent' => 15,
            'apology_coupon_days' => 30,
        ],

        'delivery' => [
            // [up to km, fee in minor units]; past the last tier the last fee applies.
            'fee_tiers' => [[3, 700], [6, 1000], [10, 1500], [15, 2000]],
            // Subtotal (minor units) from which delivery is free; 0 = never.
            'free_over' => 0,
            // Smallest delivery order (minor units); 0 = no minimum.
            'min_order' => 0,
            'avg_speed_kmh' => 25,
            // Parking, handover, stairs.
            'handoff_minutes' => 5,
        ],

        // Branch choice: lowest score wins.
        // score = distance·km + load·ratio + prep·minutes − preferred·(last branch used)
        'routing' => [
            'weight_distance' => 1.0,
            'weight_load' => 10.0,
            'weight_prep' => 0.5,
            'weight_preferred' => 3.0,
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
