<?php

return [
    'nav' => 'Users',
    'model' => 'user',
    'models' => 'users',
    'sections' => [
        'person' => 'Person',
        'access' => 'Role & access',
        'customer' => 'Customer',
    ],
    'fields' => [
        'birthday' => 'Date of birth',
        'birthday_help' => 'Customers add it once in the app for their birthday treat; only HQ can change it afterwards.',
        'phone_help' => 'They sign in to the apps with a code sent to this number.',
        'email' => 'Email',
        'email_help' => 'Needed only for admin-panel access.',
        'password' => 'Password',
        'password_help' => 'Admin-panel sign-in. Leave empty to keep the current one.',
        'locale' => 'Locale',
        'can_sign_in' => 'Can sign in',
        'role' => 'Role',
        'managed_brands' => 'Manages brands',
        'branches' => 'Works at branches',
    ],
    'roles' => [
        'hq_admin' => 'HQ admin',
        'brand_manager' => 'Brand manager',
        'branch_manager' => 'Branch manager',
        'branch_staff' => 'Branch staff',
        'driver' => 'Driver',
        'customer' => 'Customer',
    ],
    'columns' => [
        'access' => 'Access',
        'all_brands' => 'All brands',
        'last_login' => 'Last sign-in',
    ],
    'filters' => [
        'staff' => 'Staff',
        'drivers' => 'Drivers',
        'customers' => 'Customers',
    ],
];
