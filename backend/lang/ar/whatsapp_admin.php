<?php

return [
    'nav' => [
        'group' => 'الإشعارات',
        'templates' => 'قوالب واتساب',
    ],

    'templates' => [
        'model' => 'قالب واتساب',
        'models' => 'قوالب واتساب',
        'sections' => [
            'template' => 'القالب',
            'components' => 'المكوّنات',
        ],
        'fields' => [
            'name' => 'الاسم',
            'language' => 'اللغة',
            'category' => 'الفئة',
            'status' => 'الحالة',
            'body' => 'النص',
            'body_params' => 'قيم النص',
            'enabled' => 'تستخدمه المنصة',
            'enabled_help' => 'أوقفه لمنع المنصة من إرسال هذا القالب دون تعديله لدى Meta.',
            'synced_at' => 'آخر مزامنة',
            'meta_id' => 'معرّف Meta',
            'type' => 'النوع',
            'format' => 'الصيغة',
            'text' => 'النص',
            'buttons' => 'الأزرار',
            'never' => 'أبداً',
        ],
        'category' => [
            'UTILITY' => 'خدمي',
            'MARKETING' => 'تسويقي',
            'AUTHENTICATION' => 'تحقق',
        ],
        'status' => [
            'APPROVED' => 'معتمد',
            'PENDING' => 'قيد المراجعة',
            'IN_APPEAL' => 'قيد الاستئناف',
            'REJECTED' => 'مرفوض',
            'PAUSED' => 'موقوف مؤقتاً',
            'DISABLED' => 'معطّل',
            'LIMIT_EXCEEDED' => 'تجاوز الحد',
            'DELETED' => 'محذوف لدى Meta',
        ],
        'sync' => [
            'action' => 'مزامنة من Meta',
            'done' => 'تمت مزامنة القوالب',
            'done_body' => ':synced قالب (:approved معتمد)، وأُوقف :removed.',
            'failed' => 'فشلت المزامنة',
        ],
        'empty' => 'لا توجد قوالب بعد. أنشئها في WhatsApp Manager ثم زامنها من Meta.',
    ],
];
