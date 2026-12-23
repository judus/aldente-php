<?php

declare(strict_types=1);

return [
    'nodes' => env('WERFT_NODE_DIRECTORY', base_path('nodes')),
    'databases' => [
        'scratch' => [
            'label' => 'Scratch (SQLite)',
            'path' => storage_path('werft-query.sqlite'),
            'writable' => true,
        ],
    ],
    'ai_services' => [
        'openai' => [
            'label' => 'OpenAI',
            'model' => env('WERFT_OPENAI_MODEL', 'gpt-4.1-mini'),
            'key' => env('OPENAI_API_KEY'),
        ],
    ],
];
