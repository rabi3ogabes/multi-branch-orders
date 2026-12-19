<?php

return [
    'title' => 'لوحة التحكم',
    'greeting' => [
        'morning' => 'صباح الخير، :name',
        'afternoon' => 'مساء الخير، :name',
        'evening' => 'مساء الخير، :name',
    ],
    'scope' => '{1} :brands علامة · فرع واحد|[2,*] :brands علامات · :branches فروع',
    'links' => [
        'label' => 'اختصارات',
        'control_tower' => 'برج المراقبة',
        'drive_thru' => 'نافذة الدرايف ثرو',
        'reports' => 'التقارير',
    ],
    'today' => [
        'heading' => 'اليوم',
        'orders' => 'طلبات اليوم',
        'orders_hint' => 'آخر :days يومًا في الخط',
        'revenue' => 'إيرادات اليوم',
        'revenue_hint' => 'دون الطلبات المرفوضة أو الملغاة',
        'live' => 'الطلبات الجارية',
        'live_hint' => ':late متأخرة · :waiting بانتظار القبول',
        'on_time' => 'التوصيل في الموعد',
        'on_time_hint' => 'من :count طلبًا وصلت اليوم',
        'accept' => 'متوسط زمن القبول',
        'accept_hint' => ':count طلبًا قُبلت اليوم',
        'drivers' => 'السائقون المتصلون',
        'drivers_hint' => ':busy في رحلة الآن',
    ],
    'trend' => [
        'heading' => 'الطلبات',
        'description' => 'عدد الطلبات كل يوم، آخر :days يومًا',
        'orders' => 'الطلبات',
    ],
    'board' => [
        'heading' => 'الفروع اليوم',
        'description' => 'الأعلى إيرادًا أولًا',
        'empty' => 'لا توجد فروع لعرضها بعد.',
        'orders' => '{0} لا طلبات|{1} طلب واحد|[2,*] :count طلبات',
        'live' => ':count جارية',
        'late' => ':count متأخرة',
        'status' => [
            'open' => 'مفتوح',
            'busy' => 'مزدحم',
            'paused' => 'متوقف مؤقتًا',
            'closed' => 'مغلق',
        ],
    ],
    'sec' => ':s ث',
    'min_sec' => ':m د :s ث',
];
