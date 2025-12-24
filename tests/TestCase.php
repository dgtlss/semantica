<?php

namespace Dgtlss\LaravelSemantica\Tests;

use Dgtlss\LaravelSemantica\Providers\LaravelSemanticaServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelSemanticaServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app)
    {
        // Set up environment for tests
        $config = include __DIR__.'/../config/semantica.php';
        $config['openai']['api_key'] = 'test-api-key'; // Fake API key for tests
        $config['gemini']['api_key'] = 'test-api-key'; // Fake API key for tests
        $app['config']->set('semantica', $config);
    }
}