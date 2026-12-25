<?php

declare(strict_types=1);

return [
    'nodes' => env('ALDENTE_NODE_DIRECTORY', base_path('nodes')),
    'databases' => [
        'scratch' => [
            'label' => 'Scratch (SQLite)',
            'path' => storage_path('aldente-query.sqlite'),
            'writable' => true,
        ],
    ],
    'web_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('ALDENTE_WEB_HOSTS', ''))))),
    'ai_services' => [
        'openai' => [
            'label' => 'OpenAI',
            'model' => env('ALDENTE_OPENAI_MODEL', 'gpt-4.1-mini'),
            'embedding_model' => env('ALDENTE_EMBEDDING_MODEL', 'text-embedding-3-small'),
            'key' => env('OPENAI_API_KEY'),
        ],
    ],
];
