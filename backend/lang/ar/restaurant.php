<?php

return [
    'push' => [
        'arrived_title' => 'سيارة بانتظار الطلب · #:code',
        'start_title' => 'ابدأ تحضير #:code · السيارة في الطريق',
        'start_scheduled_title' => 'ابدأ تحضير #:code · الاستلام :time',
        'new_title' => 'طلب جديد #:code',
        'auto_accepted_title' => 'طلب جديد #:code · قُبل تلقائيًا',
        'escalated_title' => 'الطلب #:code ما زال بانتظار القبول',
        'cancelled_title' => 'أُلغي الطلب #:code',
        'body' => '{1} صنف واحد · :total|{2} صنفان · :total|[3,10] :count أصناف · :total|[11,*] :count صنفًا · :total',
    ],

    'errors' => [
        'wrong_app' => 'هذه الميزة متاحة في تطبيق المطعم فقط.',
        'close_today_managers' => 'إغلاق الفرع لبقية اليوم متاح لمدير الفرع فقط.',
        'not_on_menu' => 'هذا الصنف غير موجود في قائمة هذا الفرع.',
        'busy_minutes' => 'اختر 10 أو 20 أو 30 دقيقة إضافية.',
        'pause_minutes' => 'اختر إيقافًا مؤقتًا لمدة 15 أو 30 أو 60 دقيقة.',
        'history_range' => 'اختر فترة لا تزيد على :days يومًا.',
    ],
];
