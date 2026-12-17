<?php

return [
    'nav' => [
        'group' => 'Analytics',
        'label' => 'Prep-time model',
    ],
    'page' => [
        'title' => 'Prep-time model',
        'subheading' => 'Each branch learns its own kitchen every night. A branch switches to the learned model (v2) only when it beats the standard estimate (v1) on recent orders; otherwise it keeps v1.',
    ],
    'columns' => [
        'branch' => 'Branch',
        'in_use' => 'In use',
        'last_run' => 'Last training',
        'samples' => 'Orders learned from',
        'mae_v1' => 'Avg. error v1',
        'mae_v2' => 'Avg. error v2',
        'improvement' => 'Improvement',
        'trained_at' => 'Trained',
    ],
    'status' => [
        'activated' => 'Active',
        'thin_data' => 'Not enough orders yet',
        'not_better' => 'Not better than v1',
    ],
    'actions' => [
        'retrain' => 'Retrain now',
        'retrain_confirm' => 'Train this branch\'s model on its recent orders now. It replaces the current model only if it beats v1.',
        'retrained' => ':branch retrained',
    ],
    'minutes' => ':value min',
    'never_trained' => 'Not trained yet',
    'empty' => 'No branches yet',
];
