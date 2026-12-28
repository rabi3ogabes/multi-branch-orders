<?php

return [
    'status' => [
        'placed' => 'تم استلام الطلب',
        'pending_acceptance' => 'بانتظار تأكيد المطعم',
        'accepted' => 'تم قبول الطلب',
        'preparing' => 'جارٍ التحضير',
        'ready' => 'الطلب جاهز',
        'driver_assigned' => 'المندوب في طريقه إلى المطعم',
        'driver_at_branch' => 'المندوب في المطعم',
        'picked_up' => 'استلم المندوب الطلب',
        'on_the_way' => 'في الطريق إليك',
        'arrived' => 'المندوب وصل',
        'delivered' => 'تم التوصيل',
        'rejected' => 'اعتذر المطعم عن الطلب',
        'cancelled_by_customer' => 'تم الإلغاء',
        'cancelled_by_branch' => 'ألغى المطعم الطلب',
        'not_accepted' => 'لم يتمكّن المطعم من تأكيد الطلب في الوقت المحدد',
        'failed_delivery' => 'تعذّر التوصيل',
        'refunded' => 'تم استرداد المبلغ',
    ],

    'saved_address_label' => 'المنزل',

    'unavailable' => [
        'outside_zone' => 'لا نوصّل إلى هذا العنوان حاليًا.',
        'closed' => 'مغلق الآن. يفتح الساعة :time.',
        'closed_today' => 'مغلق الآن.',
        'paused' => 'لا نستقبل طلبات الآن. نعود الساعة :time.',
        'items' => 'غير متوفر حاليًا: :items.',
        // A dish HQ keeps to some order types ("Fries is for delivery and pickup only.").
        'order_types' => '«:item» :types فقط.',
        'type_and' => ' و',
        'for_type' => [
            'delivery' => 'للتوصيل',
            'pickup' => 'للاستلام من الفرع',
            'drive_thru' => 'للطلب من السيارة',
        ],
        'overloaded' => 'ضغط طلبات كبير الآن. حاول مرة أخرى بعد دقائق.',
        'branch_inactive' => 'هذا الفرع لا يستقبل طلبات.',
        'min_order' => 'الحد الأدنى لطلب التوصيل :amount.',
    ],

    'cart' => [
        'product_missing' => 'هذا الصنف لم يعد في القائمة.',
        'option_invalid' => 'أحد الخيارات لم يعد متاحًا.',
        'option_duplicate' => 'يمكن اختيار كل خيار مرة واحدة.',
        'group_min' => 'اختر :min على الأقل من «:group».',
        'group_max' => 'اختر :max كحد أقصى من «:group».',
        'empty' => 'سلتك فارغة.',
    ],

    'coupon' => [
        'invalid' => 'هذا الرمز غير صالح.',
        'expired' => 'انتهت صلاحية هذا الرمز.',
        'not_started' => 'هذا الرمز غير مفعّل بعد.',
        'used_up' => 'نفد استخدام هذا الرمز.',
        'already_used' => 'استخدمت هذا الرمز من قبل.',
        'wrong_brand' => 'هذا الرمز لمطعم آخر.',
        'min_subtotal' => 'أضف :amount لاستخدام هذا الرمز.',
        'wrong_branch' => 'هذا الرمز لفرع آخر من هذا المطعم.',
        'sign_in' => 'سجّل الدخول لاستخدام هذا الرمز.',
        'first_order_only' => 'هذا الرمز لطلبك الأول فقط.',
        'delivery_only' => 'هذا الرمز لطلبات التوصيل.',
        'no_items' => 'لا يشمل هذا الرمز أيًّا من الأصناف في سلتك.',
        'bogo_needs_two' => 'أضف صنفًا مؤهلًا آخر لتحصل على واحد مجانًا.',
    ],

    'payment' => [
        'card_unavailable' => 'الدفع بالبطاقة غير متاح بعد. يرجى الدفع نقدًا.',
        'failed' => 'لم تتم عملية الدفع. جرّب طريقة أخرى.',
    ],

    'errors' => [
        'idempotency_mismatch' => 'أُرسل هذا الطلب من قبل بتفاصيل مختلفة.',
        'cannot_cancel' => 'بدأ المطعم في تحضير الطلب، لذا لا يمكن إلغاؤه من هنا.',
        'transition' => 'لا يمكن نقل الطلب من «:from» إلى «:to».',
        'delivery_only' => 'حالة «:to» لطلبات التوصيل فقط.',
        'pickup_only' => 'التسليم من الفرع لطلبات الاستلام فقط.',
        'not_paid' => 'لم يُدفع شيء، فلا يوجد ما يُسترد.',
        'staff_status' => 'لا يستطيع المطعم تعيين هذه الحالة.',
        'trip_not_ready' => 'الطلب :code ضمن الرحلة نفسها ولم يجهز بعد.',
    ],

    'drive_thru' => [
        'lane' => 'المسار :number',
        'unavailable' => 'لا تتوفر خدمة السيارات في هذا الفرع. اختر الاستلام أو فرعًا آخر.',
        'car_needed' => 'أخبرنا بسيارتك (رقم اللوحة واللون) لنوصل طلبك إليها.',
        'pick_lane' => 'في أي مسار أنت؟',
        'pickup_time_unavailable' => 'وقت الاستلام هذا غير متاح. اختر وقتًا آخر.',
        'no_such_lane' => 'لا يوجد هذا المسار في الفرع.',
        'not_drive_thru' => 'هذا ليس طلب سيارات.',
        'order_closed' => 'هذا الطلب مغلق بالفعل.',
    ],
];
