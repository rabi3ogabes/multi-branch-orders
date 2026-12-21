<?php

return [
    'nav' => 'التكاملات',
    'model' => 'مزوّد',
    'models' => 'المزوّدون',
    'subheading' => 'الخدمات التي ترسل عبرها سفرة: البريد والإشعارات والرسائل النصية وواتساب والخرائط. فعّل مزوّدًا واحدًا لكل قناة، والقناة التي لا مزوّد مفعّلًا لها تستخدم إعدادات الخادم.',
    'delete_help' => 'ترجع هذه القناة إلى إعدادات الخادم، أو تتوقف إن لم توجد.',

    'channels' => [
        'email' => 'البريد الإلكتروني',
        'push' => 'الإشعارات',
        'sms' => 'الرسائل النصية',
        'whatsapp' => 'واتساب',
        'maps' => 'الخرائط',
    ],

    'drivers' => [
        'smtp' => 'بريد SMTP',
        'fcm' => 'Firebase Cloud Messaging',
        'whatsapp_cloud' => 'واتساب Cloud API (ميتا)',
        'google_maps' => 'خرائط Google',
    ],

    'sections' => [
        'provider' => 'المزوّد',
        'settings' => 'الاتصال',
        'settings_help' => 'تُحفظ البيانات السرية مشفّرة ولا تُعرض مرة أخرى.',
    ],

    'fields' => [
        'channel' => 'القناة',
        'driver' => 'الخدمة',
        'name' => 'الاسم',
        'name_help' => 'للتمييز فقط، مثل «Office 365» أو «Firebase (الإنتاج)».',
        'active' => 'مستخدَم',
        'active_help' => 'تفعيله يوقف المزوّدين الآخرين لنفس القناة.',
        'secret_kept' => 'محفوظ. اتركه فارغًا لإبقائه.',

        'smtp' => [
            'host' => 'الخادم',
            'port' => 'المنفذ',
            'encryption' => 'الحماية',
            'username' => 'اسم المستخدم',
            'password' => 'كلمة المرور',
            'from_address' => 'عنوان المرسل',
            'from_name' => 'اسم المرسل',
        ],
        'fcm' => [
            'service_account' => 'حساب الخدمة (JSON)',
            'web_api_key' => 'مفتاح Web API',
            'web_sender_id' => 'معرّف المرسل',
            'web_app_id' => 'معرّف تطبيق الويب',
            'web_vapid_key' => 'مفتاح إشعارات الويب (VAPID)',
            'android_app_customer' => 'معرّف تطبيق Android: العميل',
            'android_app_restaurant' => 'معرّف تطبيق Android: المطعم',
            'android_app_driver' => 'معرّف تطبيق Android: السائق',
            'android_api_key' => 'مفتاح Android API',
        ],
        'whatsapp_cloud' => [
            'phone_number_id' => 'معرّف رقم الهاتف',
            'business_account_id' => 'معرّف حساب واتساب للأعمال',
            'access_token' => 'رمز الوصول',
            'app_secret' => 'سرّ التطبيق',
            'verify_token' => 'رمز التحقق من الويب هوك',
            'display_number' => 'رقم النشاط',
            'api_version' => 'إصدار Graph API',
        ],
        'google_maps' => [
            'api_key' => 'مفتاح API',
            'map_type' => 'نمط الخريطة',
        ],
    ],

    'help' => [
        'smtp' => [
            'host' => 'مثل smtp.office365.com أو smtp.gmail.com',
            'encryption' => 'TLS (المنفذ 587) لمعظم الخدمات، وSSL للمنفذ 465.',
            'from_address' => 'يرى العملاء والمديرون الرسائل من هذا العنوان.',
        ],
        'fcm' => [
            'service_account' => 'من Firebase: إعدادات المشروع ← حسابات الخدمة ← إنشاء مفتاح خاص جديد. الصق الملف كاملًا.',
            'web_api_key' => 'إعدادات المشروع ← عام ← تطبيق الويب. مطلوب لإشعارات المتصفح في تطبيق الويب.',
            'web_vapid_key' => 'إعدادات المشروع ← Cloud Messaging ← شهادات Web Push ← زوج المفاتيح.',
            'android_app_customer' => 'إعدادات المشروع ← عام ← إضافة تطبيق ← Android، مرة لكل تطبيق: com.multibrand.customer وcom.multibrand.restaurant وcom.multibrand.driver. انسخ معرّف كل تطبيق (1:…:android:…). تأخذه التطبيقات عند فتحها؛ أعد بناء ملفات APK لتصل الإشعارات والتطبيق مغلق أيضًا.',
            'android_api_key' => 'اختياري. من ملف google-services.json لأي تطبيق Android ‏(current_key). إن تُرك فارغًا يُستخدم مفتاح Web API.',
        ],
        'whatsapp_cloud' => [
            'phone_number_id' => 'من Meta for Developers ← تطبيقك ← WhatsApp ← إعداد API.',
            'business_account_id' => 'يظهر بجانب معرّف رقم الهاتف، ويُستخدم لمزامنة قوالب الرسائل.',
            'access_token' => 'رمز دائم لمستخدم نظام لديه صلاحية whatsapp_business_messaging.',
            'app_secret' => 'من إعدادات التطبيق ← أساسي. يوقّع إشعارات التسليم والردود.',
            'verify_token' => 'أي كلمة سرية، وأدخل نفسها في Meta مع رابط الاستدعاء :url',
            'display_number' => 'الرقم الذي يراسله العملاء مع رمز الدولة، مثل ‎+97450000000.',
        ],
        'google_maps' => [
            'api_key' => 'من Google Cloud ← APIs & Services ← Credentials. فعّل Map Tiles API، ثم قيّد المفتاح بهذه الواجهة وبالموقع :site* (والتطبيقات ترسل هذا العنوان أيضًا). أسماء الشوارع تظهر بلغة كل مستخدم.',
        ],
    ],

    'upload' => [
        'label' => 'ملفات Firebase',
        'help' => 'أسقط الملفات التي يعطيك إياها Firebase فتمتلئ الحقول أدناه: مفتاح حساب الخدمة (.json)، وملف google-services.json لتطبيق Android، وإعدادات تطبيق الويب (firebaseConfig محفوظة كملف .js أو .txt). لا يُحفظ شيء غيرها.',
        'done' => 'تمت القراءة من ملفاتك',
        'nothing' => 'لا شيء يُملأ من هذه الملفات',
        'filled' => 'امتلأ: :fields. اضغط حفظ لإبقائها.',
        'apple' => 'ملف GoogleService-Info.plist لتطبيقات iPhone، ولم تُبنَ بعد: لا شيء يُملأ منه.',
        'unknown' => ':file ليس من ملفات Firebase التي تعرفها هذه الصفحة.',
        'no_match' => 'ملف :kind لا يحوي أيًّا من تطبيقاتنا (com.multibrand.customer أو .restaurant أو .driver).',
        'kinds' => [
            'service_account' => 'حساب الخدمة',
            'android' => 'Android',
            'web' => 'الويب',
            'apple' => 'Apple',
        ],
    ],
    'options' => [
        'tls' => 'TLS ‏(STARTTLS)',
        'ssl' => 'SSL',
        'none' => 'بدون',
        'roadmap' => 'خريطة الطرق',
        'satellite' => 'قمر صناعي',
        'terrain' => 'تضاريس',
    ],

    'columns' => [
        'check' => 'الفحص',
        'checked_at' => 'آخر فحص',
        'never_checked' => 'لم يُفحص بعد',
    ],

    'empty' => [
        'heading' => 'لا يوجد مزوّدون بعد',
        'description' => 'أضف مزوّد البريد أو الإشعارات أو الرسائل النصية أو واتساب أو الخرائط. حتى ذلك الحين تُستخدم إعدادات الخادم.',
    ],

    'check' => [
        'action' => 'فحص',
        'heading' => 'فحص :name',
        'description' => 'يتصل بالخدمة بالإعدادات المحفوظة، ولا يُرسل شيء للعملاء.',
        'description_send' => 'يرسل رسالة اختبار واحدة بالإعدادات المحفوظة.',
        'submit' => 'ابدأ الفحص',
        'recipient' => 'أرسل الاختبار إلى',
        'ok' => 'يعمل بنجاح',
        'not_ok' => 'فشل الفحص',
        'failed' => 'ردّت الخدمة: :reason',
        'recipient_email' => 'أدخل بريدًا إلكترونيًا للاختبار.',
        'email_subject' => 'رسالة اختبار من سفرة',
        'email_body' => 'هذه رسالة اختبار من لوحة سفرة. إعدادات البريد تعمل.',
        'email_sent' => 'أُرسلت رسالة اختبار إلى :to.',
        'fcm_json' => 'الصق ملف حساب الخدمة JSON كاملًا من Firebase.',
        'fcm_ok' => 'قبل Firebase حساب الخدمة (المشروع :project).',
        'whatsapp_ok' => 'تم الاتصال بـ :name ‏(:number).',
        'maps_ok' => 'قبلت خرائط Google المفتاح.',
        'unknown_driver' => 'هذه الخدمة لم تعد متاحة.',
    ],
];
