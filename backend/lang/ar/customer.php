<?php

return [
    'errors' => [
        'wrong_app' => 'هذه الخدمة متاحة في تطبيق العملاء فقط.',
    ],

    'account' => [
        'active_order' => 'لديك طلب قيد التنفيذ. يمكنك حذف حسابك بعد اكتماله.',
    ],

    'loyalty' => [
        'insufficient' => 'رصيد نقاطك لم يعد كافيًا لهذا الطلب. راجع نقاطك وحاول مرة أخرى.',
    ],

    'referral' => [
        'invalid' => 'رمز الدعوة غير صحيح.',
    ],

    'rating' => [
        'not_delivered' => 'يمكنك تقييم الطلب بعد توصيله.',
        'too_late' => 'يمكن تقييم الطلبات خلال :days أيام من التوصيل.',
        'already_rated' => 'لقد قيّمت هذا الطلب من قبل.',
        'delivery_required' => 'يرجى تقييم التوصيل أيضًا.',
        'delivery_not_allowed' => 'لا يوجد توصيل لتقييمه في هذا الطلب.',
    ],

    'ledger' => [
        'earn' => 'نقاط مكتسبة',
        'redeem' => 'نقاط مستخدمة',
        'referral_bonus' => 'مكافأة دعوة صديق',
        'welcome_bonus' => 'مكافأة ترحيبية',
        'reversal' => 'نقاط مستردة',
        'adjustment' => 'تعديل',
        'birthday_bonus' => 'هدية عيد الميلاد',
        'expire' => 'نقاط منتهية الصلاحية',
        'partner_earn' => 'نقاط من :partner',
        'partner_redeem' => 'نقاط مستخدمة في :partner',
        'reward_claim' => 'مكافأة: :reward',
        'badge_bonus' => 'وسام: :badge',
    ],

    'vehicles' => [
        'duplicate' => 'لديك سيارة محفوظة بهذا الرقم.',
        'too_many' => 'يمكنك حفظ :max سيارات كحد أقصى.',
    ],

    'profile' => [
        'birthday_locked' => 'تاريخ ميلادك محفوظ مسبقًا. لتصحيحه، يُرجى التواصل معنا.',
        'birthday_too_young' => 'يجب أن يكون عمرك :age عامًا على الأقل.',
    ],

    // القسائم الشخصية في المحفظة، حسب سبب منحها.
    'coupons' => [
        'reasons' => [
            'birthday' => 'هدية عيد ميلادك',
            'apology' => 'مع خالص اعتذارنا',
            'welcome' => 'هدية الترحيب',
            'win_back' => 'اشتقنا إليك',
            'cross_brand' => 'جرّب شيئًا جديدًا',
            'reward' => 'مكافأتك',
            'stamp_card' => 'مكافأة بطاقة الأختام',
            'referral' => 'مكافأة الدعوة',
            'default' => 'قسيمة خاصة بك',
        ],
    ],
];
