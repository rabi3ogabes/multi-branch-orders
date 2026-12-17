<?php

/*
 * WhatsApp Cloud API (official Meta API only). Secrets come from the environment.
 */
return [
    // log (dev/test: writes each message to the log) | cloud (Meta Cloud API).
    'driver' => env('WHATSAPP_DRIVER', 'log'),

    'cloud' => [
        'graph_url' => env('WHATSAPP_GRAPH_URL', 'https://graph.facebook.com'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v23.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        // Signs every webhook POST (X-Hub-Signature-256).
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        // Echoed back on the webhook's GET verification handshake.
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'timeout' => 10,
    ],

    // The business number customers message, E.164, for wa.me links and QR codes.
    'display_number' => env('WHATSAPP_DISPLAY_NUMBER'),

    // The company this WhatsApp number orders for. Empty: the first company.
    'company_id' => env('WHATSAPP_COMPANY_ID'),

    // Language of replies when the customer's message gives no clue (ar | en).
    'default_locale' => env('WHATSAPP_DEFAULT_LOCALE', 'ar'),

    // Ordering entry: "Hi" or a QR code's prefilled text gets the brand menu, then a
    // single-use sign-in link to the customer web app (/wa/{token}?b={brand}).
    'ordering' => [
        'link_ttl_minutes' => 30,
        // Any other message re-sends the menu at most this often (greetings and QR
        // codes always get it).
        'menu_cooldown_minutes' => 10,
        // Prefilled QR text carries the brand as "#b:{slug}", e.g. "Hi! #b:burger-house".
        'brand_tag' => '#b:',
    ],

    // Replies that switch WhatsApp messages off and on (trimmed, case-insensitive).
    'keywords' => [
        'stop' => ['stop', 'unsubscribe', 'إيقاف', 'ايقاف', 'الغاء الاشتراك', 'إلغاء الاشتراك'],
        'start' => ['start', 'subscribe', 'ابدأ', 'ابدا', 'اشتراك'],
        'greetings' => [
            'hi', 'hello', 'hey', 'hii', 'menu', 'order', 'start order',
            'مرحبا', 'مرحباً', 'اهلا', 'أهلا', 'أهلاً', 'هلا', 'السلام عليكم', 'سلام', 'القائمة', 'اطلب', 'طلب',
        ],
    ],

    // Webhook deliveries Meta may make per minute from one address before we throttle.
    'webhook_rate_per_minute' => 1200,

    // Inbound message log and used/expired link tokens are pruned after this many days.
    'retention_days' => 90,

    'window' => [
        'service_hours' => 24,
        // Free entry point: a conversation started from a click-to-WhatsApp ad.
        'ctwa_hours' => 72,
    ],

    // Estimated cost per template message, in minor units of `currency`, by category.
    // Service replies and utility templates inside an open window are free. Webhook
    // pricing data replaces these estimates when it arrives.
    'currency' => env('WHATSAPP_RATE_CURRENCY', 'SAR'),
    'rates' => [
        'service' => 0,
        'utility' => (int) env('WHATSAPP_RATE_UTILITY', 4),
        'authentication' => (int) env('WHATSAPP_RATE_AUTHENTICATION', 4),
        'marketing' => (int) env('WHATSAPP_RATE_MARKETING', 17),
    ],
];
