<?php

return [
    'provider' => env('SEMANTICA_PROVIDER', 'openai'),
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('SEMANTICA_EMBEDDING_MODEL', 'text-embedding-3-small'),
        'dimensions' => (int) env('SEMANTICA_OPENAI_DIMENSIONS', 1536),
    ],
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('SEMANTICA_GEMINI_MODEL', 'gemini-embedding-2'),
        'dimensions' => (int) env('SEMANTICA_GEMINI_DIMENSIONS', 768),
    ],
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        'model' => env('SEMANTICA_OLLAMA_MODEL', 'nomic-embed-text'),
        'dimensions' => (int) env('SEMANTICA_OLLAMA_DIMENSIONS', 768),
    ],
    'driver' => env('SEMANTICA_DRIVER', 'json'), // json, pgvector or hnsw
    'similarity' => [
        'metric' => 'cosine', 'threshold' => (float) env('SEMANTICA_SIMILARITY_THRESHOLD', 0.7),
    ],
    'fields' => [], // Post::class => ['title','content']
    'auto_embed' => env('SEMANTICA_AUTO_EMBED', false),
    'queue' => env('SEMANTICA_QUEUE'), // null for synchronous processing
    'cache' => [
        'enabled' => env('SEMANTICA_CACHE_ENABLED', true), 'ttl' => 3600, 'prefix' => 'semantica:',
    ],
    'batch_size' => (int) env('SEMANTICA_BATCH_SIZE', 100),
    'usage' => env('SEMANTICA_USAGE', false),
    'pricing' => [], // 'openai:text-embedding-3-small' => ['per_million'=>0.02, 'currency'=>'USD']
];
