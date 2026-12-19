<?php

namespace Dgtlss\Semantica\Providers;

use Dgtlss\Semantica\Console\DoctorCommand;
use Dgtlss\Semantica\Console\EstimateCommand;
use Dgtlss\Semantica\Console\HealthCommand;
use Dgtlss\Semantica\Console\IndexCommand;
use Dgtlss\Semantica\Console\InstallCommand;
use Dgtlss\Semantica\Console\PruneCommand;
use Dgtlss\Semantica\Console\ReindexCommand;
use Dgtlss\Semantica\Console\SearchCommand;
use Dgtlss\Semantica\Console\StatsCommand;
use Dgtlss\Semantica\Console\UsageCommand;
use Dgtlss\Semantica\ScoutEngine;
use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Illuminate\Support\ServiceProvider;
use Laravel\Scout\EngineManager;

class SemanticaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/semantica.php', 'semantica');
        $this->app->bind(EmbeddingProviderInterface::class, fn () => EmbeddingService::provider(config('semantica')));
        $this->app->bind(EmbeddingService::class, fn ($app) => new EmbeddingService($app->make(EmbeddingProviderInterface::class), config('semantica')));
    }

    public function boot(): void
    {
        if (class_exists(EngineManager::class)) {
            $this->callAfterResolving(EngineManager::class, fn (EngineManager $manager) => $manager->extend('semantica', fn () => new ScoutEngine));
        }
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../../config/semantica.php' => config_path('semantica.php')], 'semantica-config');
            // Laravel timestamps migrations when publishing a directory. Reuse the
            // first published filename so a later install only adds new migrations.
            $paths = [];
            foreach (glob(__DIR__.'/../../database/migrations/*.php') ?: [] as $offset => $source) {
                $suffix = substr(basename($source), 17);
                $published = glob(database_path('migrations/*'.$suffix)) ?: [];
                $paths[$source] = $published[0] ?? database_path('migrations/'.date('Y_m_d_His', time() + $offset).$suffix);
            }
            $this->publishes($paths, 'semantica-migrations');
            $this->commands([
                IndexCommand::class,
                ReindexCommand::class,
                DoctorCommand::class,
                UsageCommand::class,
                HealthCommand::class,
                StatsCommand::class,
                PruneCommand::class,
                EstimateCommand::class,
                InstallCommand::class,
                SearchCommand::class,
            ]);
        }
    }
}
