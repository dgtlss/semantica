<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Embedding Provider
    |--------------------------------------------------------------------------
    |
    | The default provider for generating embeddings. Currently supports:
    | - openai
    | - anthropic
    | - gemini
    | - ollama
    | - pinecone (future)
    | - cohere (future)
    |
    */
    'provider' => env('SEMANTICA_PROVIDER', 'openai'),

    /*
    |--------------------------------------------------------------------------
    | OpenAI Configuration
    |--------------------------------------------------------------------------
    */
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('SEMANTICA_EMBEDDING_MODEL', 'text-embedding-3-small'),
        'dimensions' => 1536, // for text-embedding-3-small
    ],

    /*
    |--------------------------------------------------------------------------
    | Anthropic Configuration
    |--------------------------------------------------------------------------
    */
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('SEMANTICA_ANTHROPIC_MODEL', 'claude-3-sonnet-20240229'),
        'dimensions' => 1536, // placeholder - not currently supported
    ],

    /*
    |--------------------------------------------------------------------------
    | Gemini Configuration
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('SEMANTICA_GEMINI_MODEL', 'text-embedding-004'),
        'dimensions' => 768, // for text-embedding-004
    ],

    /*
    |--------------------------------------------------------------------------
    | Ollama Configuration
    |--------------------------------------------------------------------------
    */
    'ollama' => [
        'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),
        'model' => env('SEMANTICA_OLLAMA_MODEL', 'nomic-embed-text'),
        'dimensions' => 768, // for nomic-embed-text
    ],

    /*
    |--------------------------------------------------------------------------
    | Similarity Configuration
    |--------------------------------------------------------------------------
    */
    'similarity' => [
        'metric' => 'cosine', // cosine, euclidean, dot_product
        'threshold' => 0.7, // minimum similarity score
    ],

     /*
     |--------------------------------------------------------------------------
     | Auto Embedding
     |--------------------------------------------------------------------------
     |
     | Automatically generate embeddings when models are saved/updated.
     | Models using the HasEmbeddings trait will automatically have embeddings generated.
     |
     */
      'auto_embed' => env('SEMANTICA_AUTO_EMBED', false), // Disabled by default for security

    /*
    |--------------------------------------------------------------------------
    | Embedding Fields
    |--------------------------------------------------------------------------
    |
    | Fields to concatenate for embedding generation.
    | Defaults to 'content' if not specified per model.
    |
    */
    'fields' => [
        // 'App\Models\Post' => ['title', 'body'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    */
    'cache' => [
        'enabled' => env('SEMANTICA_CACHE_ENABLED', true),
        'ttl' => env('SEMANTICA_CACHE_TTL', 3600), // seconds
        'prefix' => 'semantica:',
    ],

    /*
    |--------------------------------------------------------------------------
    | Batch Processing
    |--------------------------------------------------------------------------
    */
    'batch_size' => env('SEMANTICA_BATCH_SIZE', 100),
];