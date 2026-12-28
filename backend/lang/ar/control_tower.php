<?php

return [
    'nav_group' => 'التحليلات',
    'nav' => 'برج المراقبة',
    'title' => 'برج المراقبة',
    'subheading' => 'كل الفروع والسائقين والتنبيهات مباشرة، تتحدّث كل 10 ثوانٍ.',
    'live' => 'مباشر',
    'updated' => 'آخر تحديث :time',

    'tiles' => [
        'active' => 'الطلبات الآن',
        'active_hint' => ':n طلبًا اليوم',
        'late' => 'متأخرة',
        'late_hint' => 'تجاوزت الموعد الموعود',
        'unaccepted' => 'غير مقبولة',
        'unaccepted_hint' => 'بانتظار «قبول»',
        'drivers' => 'السائقون المتصلون',
        'drivers_hint' => ':busy في رحلة',
        'accept' => 'متوسط القبول',
        'accept_hint' => ':n مقبولة اليوم',
        'on_time' => 'في الموعد',
        'on_time_hint' => ':n مُسلّمة اليوم',
        'revenue' => 'إيراد اليوم',
        'revenue_hint' => 'دون المرفوضة والملغاة',
    ],

    'units' => [
        'seconds' => ':n ث',
        'minutes_seconds' => ':m:s د',
    ],

    'map' => [
        'loading' => 'جارٍ تحميل الخريطة…',
        'status' => 'الحالة',
        'active' => 'طلبات نشطة',
        'late' => 'متأخرة',
        'last_seen' => 'آخر ظهور',
        'never' => 'أبدًا',
        'driver_available' => 'سائق متاح',
        'driver_busy' => 'سائق في رحلة',
    ],

    'branch_status' => [
        'open' => 'مفتوح',
        'busy' => 'مزدحم',
        'paused' => 'متوقف مؤقتًا',
        'closed' => 'مغلق',
    ],

    'feed' => [
        'title' => 'التنبيهات',
        'acknowledge' => 'تم الاطلاع',
        'acknowledged_toast' => 'تم تأكيد الاطلاع على التنبيه',
        'already_acknowledged' => 'اطّلع شخص آخر على هذا التنبيه',
        'acknowledged_by' => 'اطّلع عليه :name · :time',
        'show_acknowledged' => 'عرض الكل',
        'hide_acknowledged' => 'المفتوحة فقط',
        'empty_title' => 'لا شيء يستدعي الانتباه',
        'empty_body' => 'لا تنبيهات مفتوحة. تظهر الجديدة هنا فور حدوثها.',
    ],

    'table' => [
        'title' => 'حسب العلامة والفرع',
        'today_note' => 'اليوم بالتوقيت المحلي لكل فرع',
        'brands' => 'العلامات',
        'branches' => 'الفروع',
        'brand' => 'العلامة',
        'branch' => 'الفرع',
        'active' => 'الآن',
        'late' => 'متأخرة',
        'unaccepted' => 'غير مقبولة',
        'drivers_busy' => 'سائقون مشغولون',
        'avg_accept' => 'متوسط القبول',
        'on_time' => 'في الموعد',
        'orders_today' => 'طلبات اليوم',
        'revenue' => 'الإيراد',
        'empty_title' => 'لا فروع بعد',
        'empty_body' => 'ستظهر هنا الفروع التي تديرها.',
    ],

    'kinds' => [
        'unaccepted' => 'غير مقبول',
        'sla_breach' => 'تأخر المطبخ',
        'car_waiting' => 'سيارة تنتظر',
        'late_delivery' => 'توصيل متأخر',
        'low_rating' => 'تقييم منخفض',
        'branch_paused' => 'إيقاف تلقائي',
        'rejection_spike' => 'ارتفاع الرفض',
        'rating_drop' => 'هبوط التقييم',
        'driver_delays' => 'تأخر سائق',
        'queue_failures' => 'تعثر المهام الخلفية',
        'scheduler_stale' => 'توقف المجدول',
    ],

    'severity' => [
        'info' => 'معلومة',
        'warning' => 'تحذير',
        'critical' => 'حرج',
    ],

    'alerts' => [
        'unaccepted' => [
            'title' => 'الطلب #:code لم يُقبل بعد',
            'body' => ':branch تركه ينتظر :minutes د.',
        ],
        'sla_breach' => [
            'title' => 'الطلب #:code متأخر في المطبخ',
            'body' => ':branch تجاوز وقت التجهيز المتوقع بـ :minutes د.',
        ],
        'car_waiting' => [
            'title' => 'سيارة تنتظر الطلب #:code منذ :minutes د',
            'body' => 'في :branch، عند نافذة الدرايف ثرو.',
        ],
        'late_delivery' => [
            'title' => 'الطلب #:code متأخر على العميل',
            'body' => 'من :branch، تجاوز الموعد الموعود بـ :minutes د ولم يُسلَّم.',
        ],
        'low_rating' => [
            'title' => 'الطلب #:code قُيّم بـ :stars★',
            'body' => ':branch · :comment',
        ],
        'branch_paused' => [
            'title' => ':branch أوقف نفسه مؤقتًا',
            'body' => 'ضغط زائد بـ :load طلبًا (السعة :capacity). تتوقف الطلبات الجديدة :minutes د.',
        ],
        'rejection_spike' => [
            'title' => ':branch يخسر طلبات',
            'body' => ':rate% من الطلبات ضاعت في آخر :hours س (:lost من :orders)، والمعتاد :baseline.',
        ],
        'rating_drop' => [
            'title' => 'تقييم :branch هبط إلى :recent★',
            'body' => 'متوسط تقييم الطعام :recent★ من :count تقييمًا في آخر :days أيام، بعد أن كان :baseline★.',
        ],
        'driver_delays' => [
            'title' => ':driver يتأخر مرارًا',
            'body' => ':count تأخيرات في آخر :hours س: :late توصيلات متأخرة، :slow استلامات بطيئة.',
        ],
        'queue_failures' => [
            'title' => 'فشلت :count مهمة خلفية خلال :minutes د',
            'body' => 'قد لا تصل الإشعارات أو لا تعمل الأتمتة. راجع صفحة المهام الفاشلة في لوحة الإدارة.',
        ],
        'scheduler_stale' => [
            'title' => 'المجدول لم يعمل منذ :minutes د',
            'body' => 'تصعيد الطلبات والتوزيع والتنبيهات تعمل عبر المجدول. تحقق من مهمة cron على الخادم.',
        ],
    ],

    'notify' => [
        'open_action' => 'افتح برج المراقبة',
    ],
];
