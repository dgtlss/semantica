<?php

namespace Dgtlss\Semantica\Providers;

use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\SearchService;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\Semantica\Services\Providers\OpenAIEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\AnthropicEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\GeminiEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\OllamaEmbeddingProvider;
use Illuminate\Support\ServiceProvider;

class SemanticaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/semantica.php', 'semantica');

        $this->app->singleton(EmbeddingProviderInterface::class, function ($app): \Dgtlss\Semantica\Services\Providers\OpenAIEmbeddingProvider|\Dgtlss\Semantica\Services\Providers\AnthropicEmbeddingProvider|\Dgtlss\Semantica\Services\Providers\GeminiEmbeddingProvider|\Dgtlss\Semantica\Services\Providers\OllamaEmbeddingProvider {
            $config = config('semantica');
            $provider = $config['provider'];

            return match ($provider) {
                'openai' => new OpenAIEmbeddingProvider($config['openai']),
                'anthropic' => new AnthropicEmbeddingProvider($config['anthropic']),
                'gemini' => new GeminiEmbeddingProvider($config['gemini']),
                'ollama' => new OllamaEmbeddingProvider($config['ollama']),
                default => throw new \InvalidArgumentException("Unsupported embedding provider: {$provider}"),
            };
        });

        $this->app->singleton(EmbeddingService::class, function ($app): \Dgtlss\Semantica\Services\EmbeddingService {
            return new EmbeddingService($app->make(EmbeddingProviderInterface::class), (array) config('semantica'));
        });

        $this->app->singleton(SearchService::class, function ($app): \Dgtlss\Semantica\Services\SearchService {
            return new SearchService($app->make(EmbeddingService::class), (array) config('semantica'));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../../config/semantica.php' => config_path('semantica.php'),
            ], 'semantica-config');

            $this->publishes([
                __DIR__.'/../../database/migrations/create_embeddings_table.php' => database_path('migrations/'.date('Y_m_d_His', time()).'_create_embeddings_table.php'),
            ], 'semantica-migrations');

            $this->commands([
                \Dgtlss\Semantica\Console\IndexCommand::class,
                \Dgtlss\Semantica\Console\ReindexCommand::class,
            ]);
        }


    }
}