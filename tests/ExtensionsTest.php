<?php

use Dgtlss\Semantica\Events\BudgetExceeded;
use Dgtlss\Semantica\Events\BudgetWarning;
use Dgtlss\Semantica\Events\EmbeddingFailed;
use Dgtlss\Semantica\Events\EmbeddingGenerated;
use Dgtlss\Semantica\Events\ProviderFailedOver;
use Dgtlss\Semantica\Events\ReindexCompleted;
use Dgtlss\Semantica\Events\SearchPerformed;
use Dgtlss\Semantica\Facades\Semantica;
use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\Passages;
use Dgtlss\Semantica\Tests\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

class Chapter extends Post
{
    /** @return array<string,mixed> */
    public function embeddingOptions(): array
    {
        return ['chunk_size' => 6, 'strategy' => 'fixed', 'overlap' => 0];
    }
}
it('splits long and multibyte documents without losing overlap', function () {
    $post = new Post(['content' => str_repeat('字', 8001)]);
    expect(array_map('mb_strlen', Passages::split($post)))->toBe([8000, 1]);
    config(['semantica.chunking' => ['chunk_size' => 5, 'strategy' => 'fixed', 'overlap' => 2]]);
    $post->setAttribute('content', '中文ABCDEF');
    expect(Passages::split($post))->toBe(['中文ABC', 'BCDEF']);
    config(['semantica.chunking.overlap' => 5]);
    expect(fn () => Passages::split($post))->toThrow(InvalidArgumentException::class);
});
it('returns the best matching passage once and paginates parents with filters', function () {
    Semantica::fake(['orange' => [0., 1.], 'violet' => [1., 0.], 'purple' => [1., 0.], 'yellow' => [0.8, 0.6]]);
    $a = Chapter::create(['content' => 'orangevioletviolet']);
    $b = Chapter::create(['content' => 'yellow']);
    Chapter::create(['content' => 'violet', 'tenant' => 2]);
    Semantica::assertEmbedded($a, 3);
    $builder = Chapter::semanticSearch('purple')->where('tenant', 1)->threshold(0.75);
    $hits = $builder->hits();
    expect($hits)->toHaveCount(2)->and($hits[0]['passage'] ?? null)->toBe('violet')
        ->and($hits[0]['model']->is($a))->toBeTrue();
    $page = $builder->paginate(1, page: 2);
    expect($page->total())->toBe(2)->and($page->items()[0]->is($b))->toBeTrue();
    expect(Chapter::hybridSearch('orange')->keywordWeight(1)->limit(1)->get()->modelKeys())->toBe([$a->getKey()]);
    Semantica::assertNothingFailed();
    Http::assertNothingSent();
});
it('uses stored vectors for recommendations and excludes the source', function () {
    $fake = Semantica::fake(['one' => [1., 0.], 'two' => [1., 0.], 'three' => [0., 1.]]);
    $source = Post::create(['content' => 'one']);
    $target = Post::create(['content' => 'two']);
    Post::create(['content' => 'three']);
    expect($source->similar(5)->modelKeys())->toBe([$target->getKey()])
        ->and($source->similar()->where('tenant', 2)->get())->toBeEmpty()
        ->and($fake->requests)->toHaveCount(3);
});
it('reuses passages and replaces a document atomically', function () {
    $fake = Semantica::fake(['broken' => new RuntimeException('down')]);
    $doc = Chapter::create(['content' => 'violetorange']);
    $doc->update(['content' => 'violetyellow']);
    expect($fake->requests)->toBe(['violet', 'orange', 'yellow']);
    $before = Embedding::orderBy('part')->pluck('fingerprint')->all();
    expect(fn () => $doc->update(['content' => 'orangebroken']))->toThrow(RuntimeException::class);
    expect(Embedding::orderBy('part')->pluck('fingerprint')->all())->toBe($before)->and($fake->failures)->toHaveCount(1);
});
it('reports stale and missing data, estimates offline, prunes orphans and reconciles', function () {
    Semantica::fake();
    $a = Chapter::create(['content' => 'violetorange']);
    $b = Chapter::create(['content' => 'orange']);
    $args = ['model' => Chapter::class];
    expect(Artisan::call('semantica:health'))->toBe(0);
    Chapter::whereKey($a->getKey())->update(['content' => 'yellow']);
    Chapter::whereKey($b->getKey())->forceDelete();
    expect(Artisan::call('semantica:health'))->toBe(1)->and(Artisan::output())->toContain('1 stale', '1 unmatched');
    expect(Artisan::call('semantica:prune', ['--dry-run' => true]))->toBe(0)->and(Embedding::count())->toBe(3);
    expect(Artisan::call('semantica:prune'))->toBe(0)->and(Embedding::count())->toBe(2);
    expect(Artisan::call('semantica:index', $args))->toBe(0)->and(Artisan::call('semantica:health'))->toBe(0);
    expect(Artisan::call('semantica:stats'))->toBe(0)->and(Artisan::output())->toContain('Chapter');
    expect(Artisan::call('semantica:estimate', $args))->toBe(0)->and(Artisan::output())->toContain('1 requests');
    Http::assertNothingSent();
});
it('runs the playground, reports usage and dispatches typed events', function () {
    Event::fake([EmbeddingGenerated::class, SearchPerformed::class, ReindexCompleted::class, EmbeddingFailed::class]);
    config(['semantica.openai.dimensions' => 2, 'semantica.cache.enabled' => false]);
    Http::fake(['*' => Http::response(['data' => [['embedding' => [1, 0]]], 'usage' => ['prompt_tokens' => 25]])]);
    Chapter::create(['content' => 'violetorange']);
    expect(Artisan::call('semantica:reindex', ['model' => Chapter::class]))->toBe(0);
    expect(Artisan::call('semantica:search', ['query' => 'title']))->toBe(0)->and(Artisan::output())->toContain('25 tokens', 'violet');
    Event::assertDispatched(EmbeddingGenerated::class);
    Event::assertDispatched(SearchPerformed::class);
    Event::assertDispatched(ReindexCompleted::class, fn ($e) => $e->records === 1);
});
it('reserves spend, warns, reconciles actual usage and blocks over-budget requests', function (string $period) {
    Event::fake([BudgetExceeded::class, BudgetWarning::class, EmbeddingFailed::class]);
    config(['semantica.openai.dimensions' => 2, 'semantica.budget' => [$period => 2, 'currency' => 'GBP', 'warnings' => [50], 'action' => 'pause'], 'semantica.pricing' => ['openai:text-embedding-3-small' => ['per_million' => 1000000, 'currency' => 'GBP']]]);
    Http::fake(['*' => Http::response(['data' => [['embedding' => [1, 0]]], 'usage' => ['prompt_tokens' => 2]])]);
    $service = app(EmbeddingService::class);
    $service->generateEmbedding('one');
    $service->generateEmbedding('one');
    expect(fn () => $service->generateEmbedding('two'))->toThrow(RuntimeException::class, 'Embedding paused');
    expect((float) DB::table('semantica_usage')->sum('cost'))->toBe(2.0);
    Http::assertSentCount(1);
    Event::assertDispatched(BudgetWarning::class);
    Event::assertDispatched(BudgetExceeded::class);
    Event::assertDispatched(EmbeddingFailed::class);
})->with(['daily', 'monthly']);
it('fails over only after transient errors and only into a declared compatible space', function () {
    Event::fake([ProviderFailedOver::class]);
    config(['semantica.openai.dimensions' => 2, 'semantica.openai.space' => 'shared', 'semantica.ollama.space' => 'shared', 'semantica.ollama.dimensions' => 2, 'semantica.failover.openai' => ['gemini', 'ollama']]);
    Http::fake(['api.openai.com/*' => Http::response([], 503), 'localhost:11434/*' => Http::response(['embeddings' => [[1, 0]]])]);
    expect(Semantica::generateEmbedding('hello'))->toBe([1, 0]);
    Event::assertDispatched(ProviderFailedOver::class, fn ($e) => $e->fallback === 'ollama');
    Http::assertSentCount(4);
});
if (getenv('SEMANTICA_TEST_DB') === 'pgsql') {
    it('deduplicates native passage matches before the result limit', function (string $driver) {
        config(['semantica.driver' => $driver]);
        Semantica::fake(['orange' => [1., 0.], 'yellow' => [0.8, 0.6]]);
        Chapter::create(['content' => 'orangeorangeorangeorange']);
        Chapter::create(['content' => 'yellow']);
        expect(Chapter::semanticSearch('orange')->limit(2)->hits())->toHaveCount(2);
    })->with(['pgvector', 'hnsw']);
}

it('keeps a failed reservation out of spend and never sends a query to an incompatible provider', function () {
    config(['semantica.openai.space' => 'a', 'semantica.ollama.space' => 'b', 'semantica.ollama.dimensions' => 1536, 'semantica.failover.openai' => ['ollama'],
        'semantica.budget.daily' => 10, 'semantica.pricing' => ['openai:text-embedding-3-small' => ['per_million' => 1, 'currency' => 'GBP']]]);
    Http::fake(['api.openai.com/*' => Http::response([], 503)]);
    expect(fn () => Semantica::generateEmbedding('sample'))->toThrow(RuntimeException::class, '503');
    Http::assertSentCount(3);
    expect(DB::table('semantica_usage')->count())->toBe(0);
});

it('accounts for a named replica using the actual provider and keeps unknown usage estimated', function () {
    config(['semantica.openai.space' => 'model-a', 'semantica.openai.dimensions' => 2, 'semantica.failover.openai' => ['replica'],
        'semantica.replica' => ['space' => 'model-a', 'driver' => 'openai', 'base_url' => 'https://replica.test/v1', 'api_key' => 'test-only', 'dimensions' => 2, 'model' => 'replica-a'],
        'semantica.budget.monthly' => 10, 'semantica.pricing' => ['openai:text-embedding-3-small' => ['per_million' => 1, 'currency' => 'GBP'], 'replica:replica-a' => ['per_million' => 2, 'currency' => 'GBP']]]);
    Http::fake(['api.openai.com/*' => Http::response([], 503), 'replica.test/*' => Http::response(['data' => [['embedding' => [1, 0]]]])]);
    expect(Semantica::generateEmbedding('example'))->toBe([1, 0]);
    $entry = DB::table('semantica_usage')->sole();
    expect($entry->provider)->toBe('replica')->and((bool) $entry->estimated)->toBeTrue()->and((float) $entry->cost)->toBe(0.000004);
});
it('splits at paragraph and sentence boundaries', function () {
    $m = new Post(['content' => "Weather report.\nRead the entire guide."]);
    config(['semantica.chunking' => ['chunk_size' => 20, 'strategy' => 'paragraph']]);
    expect(Passages::split($m)[0])->toBe('Weather report.');
    config(['semantica.chunking.strategy' => 'sentence']);
    $m->setAttribute('content', 'Weather report. Read the entire guide.');
    expect(Passages::split($m)[0])->toBe('Weather report.');
});
