<?php

/*
| Marketing engine knobs (Phase 7). Business settings that HQ changes from the
| admin (weekly cap, quiet hours, paid WhatsApp) live in the settings table;
| these are the engine's technical defaults.
*/

return [

    // An order counts as won by a campaign when the customer opened one of its
    // messages this many hours before ordering. Redeeming the message's own
    // coupon always wins, whatever the time.
    'attribution_hours' => (int) env('MARKETING_ATTRIBUTION_HOURS', 48),

    // Broadcast delivery: customers per database chunk, and the most messages
    // one scheduler tick (every minute) may send before the next tick resumes.
    'broadcasts' => [
        'chunk' => (int) env('MARKETING_BROADCAST_CHUNK', 200),
        'per_tick' => (int) env('MARKETING_BROADCAST_PER_TICK', 2000),
    ],

    // Nightly segmentation (marketing:segments). Days are counted from the last
    // delivered order; money and frequency look back `window_days`.
    'segments' => [
        'window_days' => 90,
        'new_days' => 30,
        'at_risk_days' => 30,
        'lost_days' => 60,
        // R, F and M quintile scores all at least this → VIP.
        'vip_min_score' => 4,
    ],

    // Approved WhatsApp marketing template ({{1}} title, {{2}} body, {{3}} link),
    // used only when paid WhatsApp marketing is switched on.
    'whatsapp_template' => env('MARKETING_WHATSAPP_TEMPLATE', 'marketing_offer'),

];
