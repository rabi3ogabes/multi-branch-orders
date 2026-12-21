<?php

/*
| Marketing engine: admin screens (campaigns, broadcasts, dashboard), segment
| and trigger names, and the generic message used when a campaign has no
| words of its own. Customer-facing campaign copy lives in campaigns.php.
*/

return [

    'triggers' => [
        'welcome' => 'Welcome after the first order',
        'abandoned_cart' => 'Abandoned cart',
        'rating_request' => 'Rating request',
        'win_back' => 'Win-back',
        'birthday' => 'Birthday reward',
        'cross_brand' => 'Cross-brand discovery',
        'points_expiring' => 'Points expiring',
        'idle_capacity' => 'Quiet-kitchen flash offer',
        'moment' => 'Lunch, late night & rainy days',
        'broadcast' => 'Broadcast',
    ],

    'segments' => [
        'new' => 'New',
        'active' => 'Active',
        'at_risk' => 'At risk',
        'lost' => 'Lost',
        'vip' => 'VIP',
    ],

    'broadcasts' => [
        'status' => [
            'draft' => 'Draft',
            'scheduled' => 'Scheduled',
            'sending' => 'Sending',
            'sent' => 'Sent',
            'cancelled' => 'Cancelled',
        ],
    ],

    'fallback_copy' => [
        'title' => 'Something new for you',
        'body' => 'Open the app to see what we picked for you today.',
    ],

    'message' => [
        'open' => 'Open',
    ],

    'admin' => [
        'nav' => [
            'group' => 'Marketing',
            'dashboard' => 'Campaign results',
            'campaigns' => 'Automatic campaigns',
            'broadcasts' => 'Broadcasts',
        ],

        'all_brands' => 'All brands',
        'hours' => 'hours',
        'minutes' => 'min',
        'days' => 'days',

        'channel' => [
            'auto' => 'Push, or WhatsApp when free',
            'push' => 'Push only',
            'help' => 'WhatsApp is used only inside the free 24-hour window, or as a paid template when paid WhatsApp marketing is switched on.',
        ],

        'reward' => [
            'type' => 'Reward',
            'percent' => 'Discount',
            'amount' => 'Amount off',
            'max_discount' => 'Cap the discount at',
            'max_discount_help' => 'Optional. Leave empty for no cap.',
            'min_subtotal' => 'Minimum order',
            'valid_days' => 'Valid for',
            'types' => [
                'none' => 'No coupon',
                'percent' => 'Percent off',
                'fixed' => 'Amount off',
                'free_delivery' => 'Free delivery',
                'bogo' => 'Buy one, get one free',
            ],
            'summary' => [
                'percent' => ':value% off · :days days',
                'fixed' => ':value off · :days days',
                'other' => ':type · :days days',
            ],
        ],

        'copy' => [
            'heading' => 'Message',
            'title' => 'Title',
            'body' => 'Message',
            'preview' => 'Preview',
            'placeholders' => 'Placeholders: :list',
        ],

        'duration' => [
            'none' => 'No cooldown',
            'once' => 'Once per customer',
            'days' => '{1} :count day|[2,*] :count days',
            'hours' => '{1} :count hour|[2,*] :count hours',
        ],

        'moments' => [
            'lunch' => 'Lunch',
            'late_night' => 'Late night',
            'rainy' => 'Rainy day',
        ],

        'weekdays' => [
            1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun',
        ],

        'campaigns' => [
            'model' => 'campaign',
            'models' => 'automatic campaigns',
            'subheading' => 'They run on their own. Every message respects the weekly cap, quiet hours and each customer’s opt-outs.',
            'create' => 'New brand campaign',
            'customize' => 'Customize for my brand',
            'delete_override' => 'Remove brand version',
            'invalid' => 'Choose what starts this campaign.',
            'brand_not_allowed' => 'You can only run campaigns for your own brands.',
            'already_exists' => 'This campaign already exists here. Edit it instead.',
            'enabled_help' => 'Off: nobody receives it.',
            'cooldown_help' => 'Hours before the same customer can get it again. Empty uses the default.',
            'reward_help' => 'An optional personal coupon sent with the message. {code} in the message shows it.',
            'birthday_treat_help' => 'The coupon every customer gets on their birthday, once a year: choose the discount and how many days it stays valid, or “No coupon” to send wishes only. It also waits for them in the app’s wallet.',
            'message_help' => 'Leave a field empty to use the default words shown in grey.',
            'add_step' => 'Add a step',
            'add_moment' => 'Add a moment',
            'sections' => [
                'campaign' => 'Campaign',
                'rules' => 'When it runs',
                'reward' => 'Reward',
                'birthday_treat' => 'Birthday treat',
                'message' => 'Message',
            ],
            'rules_help' => [
                'welcome' => 'After a customer’s first delivered order, with their referral code.',
                'abandoned_cart' => 'A cart left without ordering.',
                'rating_request' => 'After delivery. Low ratings go privately to the branch with an apology coupon.',
                'win_back' => 'No order for a while: each step fires once, with a bigger offer.',
                'birthday' => 'On the customer’s birthday, in their branch’s time.',
                'cross_brand' => 'After several orders from one brand, an invitation to try another.',
                'points_expiring' => 'Before loyalty points expire.',
                'idle_capacity' => 'When a branch kitchen is quiet during opening hours, customers in its area get a time-boxed offer, at most once a day.',
                'moment' => 'Lunchtime, late-night and rainy-day nudges on a schedule.',
            ],
            'fields' => [
                'trigger' => 'Starts when',
                'brand' => 'Brand',
                'name' => 'Name',
                'enabled' => 'Running',
                'cooldown' => 'Cooldown',
                'channel' => 'Channel',
                'reward' => 'Reward',
                'updated_at' => 'Updated',
                'delay_minutes' => 'Wait after the order',
                'after_minutes' => 'Wait',
                'low_stars' => 'Low rating at or below',
                'send_at' => 'Send at',
                'bonus_points' => 'Birthday points',
                'after_orders' => 'After orders from one brand',
                'days_before' => 'Remind before expiry',
                'load_below_percent' => 'Kitchen load below',
                'for_minutes' => 'For at least',
                'offer_minutes' => 'Offer lasts',
                'steps' => 'Steps',
                'step_days' => 'No order for',
                'step_percent' => 'Discount',
                'moments' => 'Moments',
                'moment_kind' => 'Moment',
                'moment_days' => 'Days',
                'moment_from' => 'From',
                'moment_to' => 'To',
            ],
        ],

        'broadcasts' => [
            'model' => 'broadcast',
            'models' => 'broadcasts',
            'subheading' => 'One message to a segment, now or later, with A/B variants. Caps, quiet hours and opt-outs still apply.',
            'create' => 'New broadcast',
            'schedule_help' => 'Your time (:timezone). Leave empty to keep it as a draft.',
            'link_help' => 'The screen the message opens, e.g. /b/burger-house. Empty opens the app home.',
            'audience_help' => 'From last night’s segmentation. Everything you pick must match.',
            'segments_help' => 'None ticked: every segment.',
            'brand_only_help' => 'Customers who order from one brand only.',
            'cross_brand_help' => 'Customers who order from two brands or more.',
            'areas_help' => 'The branch each customer orders from most.',
            'audience' => 'Audience',
            'audience_unit' => '{0} customers|{1} customer|[2,*] customers',
            'variants_help' => 'Each customer gets one variant, split by weight. Compare them on the results page.',
            'add_variant' => 'Add a variant',
            'variant' => 'Variant :key',
            'weight_help' => 'Share of the audience, relative to the other variants.',
            'send_now' => 'Send now',
            'send_now_confirm' => 'It goes to up to :count customers within a minute.',
            'sending_soon' => 'Sending within a minute.',
            'cancel' => 'Cancel',
            'cancelled' => 'Broadcast cancelled.',
            'weights_required' => 'Give at least one variant a weight above zero.',
            'sections' => [
                'details' => 'Broadcast',
                'audience' => 'Audience',
                'variants' => 'Variants',
            ],
            'fields' => [
                'name' => 'Name',
                'brand' => 'Brand',
                'scheduled_at' => 'Send at',
                'channel' => 'Channel',
                'link' => 'Opens',
                'segments' => 'Segments',
                'brand_only' => 'One brand only',
                'cross_brand' => 'Cross-brand',
                'favorite_category' => 'Favourite category',
                'areas' => 'Areas',
                'min_orders' => 'At least … orders',
                'last_order_days_gt' => 'No order for more than',
                'variant_key' => 'Variant',
                'weight' => 'Weight',
                'status' => 'Status',
                'variants' => 'Variants',
                'audience' => 'Audience',
                'sent' => 'Sent',
                'opens' => 'Opens',
            ],
        ],

        'dashboard' => [
            'title' => 'Campaign results',
            'subheading' => 'Sends, opens, orders and revenue for messages sent in the period. An order counts when its coupon was used or the message was opened shortly before.',
            'period' => 'Period',
            'last_days' => 'Last :count days',
            'from' => 'From',
            'to' => 'To',
            'sends' => 'Sends',
            'opens' => 'Opens',
            'orders' => 'Orders',
            'revenue' => 'Revenue',
            'open_rate' => 'Open rate',
            'conversion_rate' => 'Conversion',
            'open_rate_of' => ':rate% opened',
            'conversion_of' => ':rate% ordered',
            'by_campaign' => 'By campaign',
            'campaign' => 'Campaign',
            'variant' => 'Variant',
            'broadcast' => 'Broadcast',
            'empty' => 'No marketing messages were sent in this period.',
            'segments' => 'Customers by segment',
            'segments_empty' => 'Segments appear after the nightly run once customers have delivered orders.',
        ],
    ],

];
