<?php

namespace Dgtlss\LaravelSemantica\Providers;

use Dgtlss\LaravelSemantica\Services\EmbeddingService;
use Dgtlss\LaravelSemantica\Services\SearchService;
use Dgtlss\LaravelSemantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\LaravelSemantica\Services\Providers\OpenAIEmbeddingProvider;
use Dgtlss\LaravelSemantica\Services\Providers\AnthropicEmbeddingProvider;
use Dgtlss\LaravelSemantica\Services\Providers\GeminiEmbeddingProvider;
use Dgtlss\LaravelSemantica\Services\Providers\OllamaEmbeddingProvider;
use Illuminate\Support\ServiceProvider;

class LaravelSemanticaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/semantica.php', 'semantica');

        $this->app->singleton(EmbeddingProviderInterface::class, function ($app): \Dgtlss\LaravelSemantica\Services\Providers\OpenAIEmbeddingProvider|\Dgtlss\LaravelSemantica\Services\Providers\AnthropicEmbeddingProvider|\Dgtlss\LaravelSemantica\Services\Providers\GeminiEmbeddingProvider|\Dgtlss\LaravelSemantica\Services\Providers\OllamaEmbeddingProvider {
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

        $this->app->singleton(EmbeddingService::class, function ($app): \Dgtlss\LaravelSemantica\Services\EmbeddingService {
            return new EmbeddingService($app->make(EmbeddingProviderInterface::class), (array) config('semantica'));
        });

        $this->app->singleton(SearchService::class, function ($app): \Dgtlss\LaravelSemantica\Services\SearchService {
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
                \Dgtlss\LaravelSemantica\Console\IndexCommand::class,
                \Dgtlss\LaravelSemantica\Console\ReindexCommand::class,
            ]);
        }


    }
}