<?php

namespace Dgtlss\Semantica\Tests;

use Dgtlss\Semantica\Providers\SemanticaServiceProvider;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiServiceProvider;
use Laravel\Scout\ScoutServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/migrations');
    }

    protected function getPackageProviders($app): array
    {
        return [ScoutServiceProvider::class, AiServiceProvider::class, SemanticaServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $config = include __DIR__.'/../config/semantica.php';
        $config['openai']['api_key'] = 'test-api-key';
        $config['gemini']['api_key'] = 'test-api-key';
        $app['config']->set('semantica', $config);
        $app['config']->set('scout.driver', 'semantica');
        if ($driver = getenv('SEMANTICA_TEST_DB')) {
            $app['config']->set('database.default', $driver);
            $app['config']->set('database.connections.'.$driver, [
                'driver' => $driver, 'host' => '127.0.0.1', 'port' => getenv('SEMANTICA_TEST_PORT'),
                'database' => 'semantica', 'username' => $driver === 'pgsql' ? 'postgres' : 'root', 'password' => getenv('SEMANTICA_TEST_PASSWORD') ?: '',
            ]);
        }
    }
}
