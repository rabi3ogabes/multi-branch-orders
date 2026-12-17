<?php

return [
    'nav' => [
        'group' => 'Notifications',
        'templates' => 'WhatsApp templates',
    ],

    'templates' => [
        'model' => 'WhatsApp template',
        'models' => 'WhatsApp templates',
        'sections' => [
            'template' => 'Template',
            'components' => 'Components',
        ],
        'fields' => [
            'name' => 'Name',
            'language' => 'Language',
            'category' => 'Category',
            'status' => 'Status',
            'body' => 'Body',
            'body_params' => 'Body values',
            'enabled' => 'Used by the platform',
            'enabled_help' => 'Switch off to stop the platform sending this template without touching it on Meta.',
            'synced_at' => 'Last synced',
            'meta_id' => 'Meta ID',
            'type' => 'Type',
            'format' => 'Format',
            'text' => 'Text',
            'buttons' => 'Buttons',
            'never' => 'Never',
        ],
        'category' => [
            'UTILITY' => 'Utility',
            'MARKETING' => 'Marketing',
            'AUTHENTICATION' => 'Authentication',
        ],
        'status' => [
            'APPROVED' => 'Approved',
            'PENDING' => 'Pending review',
            'IN_APPEAL' => 'In appeal',
            'REJECTED' => 'Rejected',
            'PAUSED' => 'Paused',
            'DISABLED' => 'Disabled',
            'LIMIT_EXCEEDED' => 'Limit exceeded',
            'DELETED' => 'Deleted on Meta',
        ],
        'sync' => [
            'action' => 'Sync from Meta',
            'done' => 'Templates synced',
            'done_body' => ':synced templates (:approved approved), :removed retired.',
            'failed' => 'Sync failed',
        ],
        'empty' => 'No templates yet. Create them in WhatsApp Manager, then sync from Meta.',
    ],
];
