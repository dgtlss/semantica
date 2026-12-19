<?php

use App\Models\User;
use Dgtlss\Semantica\Facades\Semantica;
use Dgtlss\Semantica\Services\IndexManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Run from a fresh Laravel application. Never use the host application's database.
putenv('DB_CONNECTION=sqlite');
putenv('DB_DATABASE=:memory:');
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::connection()->getDatabaseName() !== ':memory:') {
    throw new RuntimeException('Expected isolated SQLite database.');
}
if (Artisan::call('migrate', ['--force' => true])) {
    throw new RuntimeException(Artisan::output());
}
config(['semantica.fields' => [User::class => ['name']], 'semantica.openai.api_key' => 'fake', 'semantica.openai.dimensions' => 2]);
Http::preventStrayRequests();
Http::fake(['api.openai.com/*' => Http::response(['data' => [['embedding' => [1, 0]]]])]);
$user = User::firstOrCreate(['email' => 'user@example.test'], ['name' => 'Example', 'password' => 'test']);
foreach (['doctor', 'index', 'reindex'] as $action) {
    if (Artisan::call('semantica:'.$action, ['model' => User::class])) {
        throw new RuntimeException(Artisan::output());
    }
}
if (! Semantica::searchModels('Example', User::class)->firstOrFail()->is($user) || Semantica::search('Example')[0]['similarity'] !== 1.0) {
    throw new RuntimeException('Search failed');
}
$user->delete();
if (Artisan::call('semantica:index', ['model' => User::class]) || DB::table('semantica_embeddings')->where('generation', IndexManager::active(User::class)->id)->exists()) {
    throw new RuntimeException('Reconciliation failed');
}
echo 'OK '.app()->version()."\n";
