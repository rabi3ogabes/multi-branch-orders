<?php

return [
    'failed_jobs' => [
        'nav' => [
            'group' => 'System',
            'label' => 'Failed jobs',
        ],
        'title' => 'Failed jobs',
        'subheading' => 'Background work that gave up after its retries: notifications, webhooks, marketing. Retry it once the cause is fixed, or forget it.',
        'columns' => [
            'job' => 'Job',
            'queue' => 'Queue',
            'attempts' => 'Tries',
            'error' => 'Error',
            'failed_at' => 'Failed',
        ],
        'filters' => [
            'job' => 'Job',
            'last_day' => 'Last 24 hours',
        ],
        'actions' => [
            'retry' => 'Retry',
            'retry_confirm' => 'Put this job back on the queue to run again?',
            'retried' => 'Job queued again.',
            'retry_selected' => 'Retry selected',
            'retried_many' => ':count job(s) queued again.',
            'forget' => 'Forget',
            'forget_confirm' => 'Delete this failed job for good? It will not run again.',
            'forgotten' => 'Failed job deleted.',
            'forget_selected' => 'Forget selected',
            'forgotten_many' => ':count failed job(s) deleted.',
        ],
        'empty' => 'No failed jobs. Everything that was queued went through.',
    ],
];
