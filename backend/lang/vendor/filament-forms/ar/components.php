<?php

// Strings Filament's own Arabic translation is still missing. Laravel merges
// this file over the package's, so only the gaps are listed.
return [

    'builder' => [
        'reordering' => [
            'item' => 'كتلة',
            'position' => ':label، الموضع :position من :count',
            'moved' => 'نُقل :label إلى الموضع :position من :count',
        ],
    ],

    'file_upload' => [
        'placeholder' => 'لم تُرفع أي ملفات',
    ],

    'key_value' => [
        'actions' => [
            'move_down' => ['label' => 'نقل للأسفل'],
            'move_up' => ['label' => 'نقل للأعلى'],
        ],
        'reordering' => [
            'row' => 'صف',
            'position' => ':label، الموضع :position من :count',
            'moved' => 'نُقل :label إلى الموضع :position من :count',
        ],
    ],

    'repeater' => [
        'reordering' => [
            'item' => 'عنصر',
            'position' => ':label، الموضع :position من :count',
            'moved' => 'نُقل :label إلى الموضع :position من :count',
        ],
    ],

    'select' => [
        'error_message' => 'تعذّر تحميل الخيارات. حاول مرة أخرى.',
        'required_description' => 'اختر خيارًا.',
    ],

];
