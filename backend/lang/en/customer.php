<?php

return [
    'errors' => [
        'wrong_app' => 'This is only available in the customer app.',
    ],

    'account' => [
        'active_order' => 'You have an order in progress. You can delete your account once it is finished.',
    ],

    'loyalty' => [
        'insufficient' => 'You don’t have enough points for this any more. Please check your points and try again.',
    ],

    'referral' => [
        'invalid' => 'This invite code isn’t valid.',
    ],

    'rating' => [
        'not_delivered' => 'You can rate this order once it has been delivered.',
        'too_late' => 'Orders can be rated for :days days after delivery.',
        'already_rated' => 'You’ve already rated this order.',
        'delivery_required' => 'Please rate the delivery too.',
        'delivery_not_allowed' => 'This order had no delivery to rate.',
    ],

    'ledger' => [
        'earn' => 'Points earned',
        'redeem' => 'Points used',
        'referral_bonus' => 'Invite reward',
        'welcome_bonus' => 'Welcome reward',
        'reversal' => 'Points returned',
        'adjustment' => 'Adjustment',
        'birthday_bonus' => 'Birthday gift',
        'expire' => 'Points expired',
        'partner_earn' => 'Points earned at :partner',
        'partner_redeem' => 'Points used at :partner',
        'reward_claim' => 'Reward: :reward',
        'badge_bonus' => 'Badge: :badge',
    ],

    'vehicles' => [
        'duplicate' => 'You already saved a car with this plate.',
        'too_many' => 'You can keep up to :max cars.',
    ],

    'profile' => [
        'birthday_locked' => 'Your date of birth is already set. To correct it, please contact us.',
        'birthday_too_young' => 'You need to be at least :age years old.',
    ],

    // Personal vouchers in the wallet, by why they were given.
    'coupons' => [
        'reasons' => [
            'birthday' => 'Your birthday treat',
            'apology' => 'With our apologies',
            'welcome' => 'Welcome gift',
            'win_back' => 'We miss you',
            'cross_brand' => 'Try something new',
            'reward' => 'Your reward',
            'stamp_card' => 'Stamp card reward',
            'referral' => 'Invite reward',
            'default' => 'A voucher for you',
        ],
    ],
];
