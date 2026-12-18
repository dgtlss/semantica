<?php

namespace Dgtlss\Semantica\Tests;

use Dgtlss\Semantica\Providers\SemanticaServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadMigrationsFrom(__DIR__."/migrations");
    }

    protected function getPackageProviders($app)
    {
        return [
            SemanticaServiceProvider::class,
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