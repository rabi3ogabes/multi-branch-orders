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
        // Browser push for the customer web app. These are the public Firebase
        // web-app values (not secrets, but never commit real ones). Leave any
        // of the four empty and /firebase-messaging-sw.js answers 404.
        'web' => [
            'api_key' => env('FCM_WEB_API_KEY'),
            'project_id' => env('FCM_WEB_PROJECT_ID'),
            'sender_id' => env('FCM_WEB_SENDER_ID'),
            'app_id' => env('FCM_WEB_APP_ID'),
            // Firebase JS SDK (compat build) loaded from gstatic by the worker.
            'sdk_version' => env('FCM_WEB_SDK_VERSION', '10.14.1'),
        ],
    ],

    // Driver dispatch engine (not per company; per-company knobs are the
    // dispatch.* and driver_pay.* settings below).
    'dispatch' => [
        // Where live driver positions are searched: redis (GEO set per
        // company) or database (haversine over drivers.last_lat/lng).
        'locator' => env('DISPATCH_LOCATOR', 'redis'),
        // No routing API: road distance ≈ straight line × this factor.
        'road_factor' => 1.3,
        'speed_kmh' => 25,
        // A driver counts as live when seen within this many seconds.
        'seen_within_seconds' => 90,
        // Candidate score, lowest wins:
        // a·eta_min + b·active_orders + c/(minutes_since_last_order+1)
        // + d·(1 − rating/5) − e·same_direction
        'weights' => ['a' => 1.0, 'b' => 4.0, 'c' => 3.0, 'd' => 5.0, 'e' => 3.0],
        // How often the driver app sends its position.
        'location_interval' => ['on_trip_s' => 4, 'idle_s' => 45],
        // One stored history point per driver per this many seconds.
        'location_sample_seconds' => 30,
        // Proof of delivery: wrong codes before the lock, and the lock length.
        'otp_max_attempts' => 5,
        'otp_lock_minutes' => 10,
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
            // Unassigned this long after its first dispatch time: alert HQ.
            'alert_after_minutes' => 5,
            // Every 3 declined/expired offers widen the search by this much.
            'radius_step_km' => 2,
            // Reassign when the driver hasn't been seen for this long…
            'reassign_offline_seconds' => 90,
            // …or hasn't moved towards the branch for this long.
            'reassign_stalled_minutes' => 4,
        ],

        // Trip pay = base + per_km·km + per_extra_order·(orders−1) + peak bonus.
        'driver_pay' => [
            'base' => 500,
            'per_km' => 150,
            'per_extra_order' => 300,
            'peak_bonus' => 400,
            // Hour ranges in the branch's timezone, end exclusive.
            'peak_hours' => '12-14,19-23',
        ],

        // Points: earned on delivery per 1 major currency unit of subtotal,
        // each worth point_value minor units (100 points × 5 = SAR 5.00).
        'loyalty' => [
            'enabled' => true,
            'points_per_unit' => 1,
            'point_value' => 5,
            // At most this share of the subtotal can be paid with points…
            'max_redeem_percent' => 50,
            // …and never fewer points than this at once.
            'min_redeem_points' => 100,
            // Unspent points expire this many months after they were credited,
            // oldest first (0 = never).
            'points_expire_months' => 12,
            // Tiers by the points the last 12 months of delivered spend earn at
            // the base rate. Multipliers in percent (orders and the birthday
            // gift); free deliveries per calendar month, applied at checkout.
            'tier_silver_points' => 1000,
            'tier_gold_points' => 3000,
            'tier_platinum_points' => 7500,
            'tier_bronze_multiplier' => 100,
            'tier_silver_multiplier' => 125,
            'tier_gold_multiplier' => 150,
            'tier_platinum_multiplier' => 200,
            'tier_silver_free_deliveries' => 0,
            'tier_gold_free_deliveries' => 1,
            'tier_platinum_free_deliveries' => 3,
        ],

        // Paid once, when the invited friend's first order is delivered.
        'referral' => [
            'referrer_points' => 500,
            'referee_points' => 250,
        ],

        'marketing' => [
            'max_push_per_week' => 3,
            'quiet_hours_start' => '23:00',
            'quiet_hours_end' => '09:00',
            // Low rating: apology voucher when the rating campaign has no reward.
            'low_rating_coupon_percent' => 20,
            'low_rating_coupon_days' => 14,
            // Quiet-kitchen flash offers (idle-capacity campaign).
            'idle_capacity_percent' => 15,
            'idle_capacity_max_per_day' => 2,
            // Audience cap of one flash offer or one branch's moment.
            'idle_capacity_max_recipients' => 300,
        ],

        // Notifications hub (Phase 6). WhatsApp templates outside the free
        // 24-hour window cost money, so each kind of message needs an explicit
        // yes before the router may pay for it.
        'notifications' => [
            'paid_whatsapp_order_updates' => false,
            'paid_whatsapp_manager_alerts' => false,
            'paid_whatsapp_daily_summary' => false,
            'paid_whatsapp_marketing' => false,
            // Prep-time SLA: still in the kitchen this many minutes after the
            // predicted ready time = late; the branch managers hear once.
            'sla_alerts' => true,
            'sla_prep_grace_minutes' => 10,
            // Managers' end-of-day numbers, at this branch-local time.
            'daily_summary' => true,
            'daily_summary_time' => '23:30',
            // App installs not seen this long are forgotten (token hygiene).
            'device_prune_days' => 60,
        ],

        // Phase 8: anomaly alerts on the control tower.
        'analytics' => [
            'anomaly_alerts' => true,
            'anomaly_cooldown_minutes' => 240,
            'rejection_window_hours' => 3,
            'rejection_baseline_days' => 14,
            'rejection_min_orders' => 8,
            'rejection_spike_factor' => 2.0,
            'rejection_min_rate_percent' => 20,
            'rating_window_days' => 7,
            'rating_baseline_days' => 30,
            'rating_min_count' => 8,
            'rating_drop_stars' => 0.5,
            'driver_window_hours' => 12,
            'driver_delay_count' => 3,
            'driver_late_grace_minutes' => 10,
            'driver_slow_pickup_minutes' => 15,
        ],

        // Phase 8: reports and the weekly / monthly report e-mails.
        'reports' => [
            'prep_tolerance_minutes' => 5,
            'on_time_grace_minutes' => 0,
            'repeat_window_days' => 30,
            'cohort_months' => 6,
            'weekly_enabled' => true,
            'weekly_time' => '08:00',
            'weekly_top_products' => 5,
            'monthly_enabled' => true,
            'monthly_time' => '09:00',
            'attach_xlsx' => true,
        ],

        // Phase 8: the learned prep-time model (v2). It replaces the v1 estimate
        // for a branch only when it has enough history and beats v1.
        'prep' => [
            'v2_enabled' => true,
            'v2_window_days' => 60,
            'v2_min_samples' => 200,
            'v2_min_improvement_pct' => 5,
            'v2_ridge_lambda' => 0.05,
            // ISO weekdays (1 = Monday … 7 = Sunday).
            'v2_weekend_days' => [5, 6],
        ],

    ],

];
