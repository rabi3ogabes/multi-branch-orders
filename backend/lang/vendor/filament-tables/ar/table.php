<?php

// Strings Filament's own Arabic translation is still missing. Laravel merges
// this file over the package's, so only the gaps are listed.
return [

    'column_manager' => [
        'position' => 'الموضع :position من :count.',
        'position_in_group' => 'الموضع :position من :count في :group.',
        'reordered' => 'نُقل :column إلى الموضع :position من :count.',
        'reordered_deferred' => 'نُقل :column إلى الموضع :position من :count. طبّق الأعمدة لحفظ التغيير.',
        'reordered_in_group' => 'نُقل :column إلى الموضع :position من :count في :group.',
        'reordered_in_group_deferred' => 'نُقل :column إلى الموضع :position من :count في :group. طبّق الأعمدة لحفظ التغيير.',
        'actions' => [
            'move_up' => ['label' => 'نقل :column للأعلى'],
            'move_down' => ['label' => 'نقل :column للأسفل'],
        ],
    ],

    'columns' => [
        'editable' => [
            'saving' => 'جارٍ حفظ التغيير...',
            'saved' => 'حُفظ التغيير.',
            'failure' => 'تعذّر تأكيد الحفظ. حدّث الصفحة قبل المحاولة مرة أخرى.',
            'unavailable' => 'لم يعد بالإمكان تعديل هذا العنصر.',
        ],
    ],

    'actions' => [
        'move_record_up' => ['label' => 'نقل :label للأعلى'],
        'move_record_down' => ['label' => 'نقل :label للأسفل'],
    ],

    'reordering' => [
        'position' => ':label، الموضع :position من :count.',
        'moved' => 'نُقل :label إلى الموضع :position من :count.',
    ],

];
