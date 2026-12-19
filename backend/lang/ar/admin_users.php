<?php

return [
    'nav' => 'المستخدمون',
    'model' => 'مستخدم',
    'models' => 'المستخدمون',
    'sections' => [
        'person' => 'البيانات الشخصية',
        'access' => 'الدور والصلاحيات',
    ],
    'fields' => [
        'phone_help' => 'يدخلون التطبيقات بكود يوصلهم على هذا الرقم.',
        'email' => 'الإيميل',
        'email_help' => 'مطلوب بس لدخول لوحة الإدارة.',
        'password' => 'كلمة المرور',
        'password_help' => 'لدخول لوحة الإدارة. خلّها فاضية عشان تبقى الحالية.',
        'locale' => 'اللغة',
        'can_sign_in' => 'يقدر يدخل',
        'role' => 'الدور',
        'managed_brands' => 'يدير العلامات',
        'branches' => 'يشتغل في الفروع',
    ],
    'roles' => [
        'hq_admin' => 'مدير الإدارة العامة',
        'brand_manager' => 'مدير علامة',
        'branch_manager' => 'مدير فرع',
        'branch_staff' => 'موظف فرع',
        'driver' => 'سائق',
        'customer' => 'عميل',
    ],
    'columns' => [
        'access' => 'الصلاحية',
        'all_brands' => 'كل العلامات',
        'last_login' => 'آخر دخول',
    ],
    'filters' => [
        'staff' => 'الموظفون',
        'drivers' => 'السائقون',
        'customers' => 'العملاء',
    ],
];
