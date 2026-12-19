<?php

use Dgtlss\Semantica\Facades\Semantica;
use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\IndexManager;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\Semantica\SyncEmbedding;
use Dgtlss\Semantica\Tests\FakeProvider;
use Dgtlss\Semantica\Tests\Post;
use Dgtlss\Semantica\Traits\HasAiFeatures;
use Dgtlss\Semantica\Traits\HasEmbeddings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\AnonymousAgent;
use Laravel\Scout\Searchable;

uses(RefreshDatabase::class);

class Product extends Post
{
    use Searchable;
}
class Story extends Post
{
    use HasAiFeatures;

    /** @var list<array<string,string>>|array{source:string,column:string}|null */
    protected ?array $aiEmbeddable = [['source' => 'content', 'column' => 'old_vector']];

    /** @var array<string,string>|null */
    protected ?array $aiAppendable = ['summary' => 'Summarise {self}'];
}

beforeEach(function () {
    app()->singleton(FakeProvider::class);
    app()->instance(EmbeddingProviderInterface::class, app(FakeProvider::class));
    config(['semantica.batch_size' => 25]);
});
it('isolates cached vectors by model', function () {
    $p = app(FakeProvider::class);
    $service = app(EmbeddingService::class);
    expect($service->generateEmbedding('0'))->toBe([1.0, 0.0]);
    $p->model = 'second';
    expect($service->generateEmbedding('0'))->toBe([0.0, 1.0]);
    $service->generateEmbedding('0');
    expect($p->calls)->toBe(2);
});
it('finds the last match beyond 10000 records', function () {
    config(['semantica.batch_size' => 250]);
    $last = Post::create(['id' => 10001, 'content' => 'best']);
    $first = Post::create(['id' => 1, 'content' => 'other']);
    Semantica::embed($first);
    $g = IndexManager::active(Post::class);
    foreach (array_chunk(range(2, 10000), 250) as $chunk) {
        Post::insert(array_map(fn ($id) => ['id' => $id, 'content' => 'other'], $chunk));
        Embedding::insert(array_map(fn ($id) => ['generation' => $g?->id, 'embeddable_id' => $id, 'embeddable_type' => Post::class, 'embedding' => '[0,1]', 'fingerprint' => hash('sha256', 'other')], $chunk));
    }
    Semantica::embed($last);
    $hits = Semantica::search('best', Post::class, 1, 0.9);
    expect($hits[0]['model']->getKey())->toBe(10001)->and($hits[0]['similarity'])->toBe(1.0);
});
it('filters before taking the limit and keeps rank stable', function () {
    config(['semantica.batch_size' => 1]);
    foreach ([2, 1, 1] as $tenant) {
        Semantica::embed(Post::create(['content' => 'blue', 'tenant' => $tenant]));
    }
    $scope = Post::where('tenant', 1);
    $ids = Post::where('tenant', 1)->pluck('id')->sort(SORT_STRING)->values()->all();
    expect(Semantica::searchModels('blue', $scope, 2, 1)->modelKeys())->toBe($ids);
});
it('adds exact terms to semantic ranking', function () {
    $a = Post::create(['content' => 'replacement']);
    $b = Post::create(['content' => 'other SKU-1']);
    Semantica::embed($a);
    Semantica::embed($b);
    expect(Semantica::search('SKU-1')[0]['model']->is($a))->toBeTrue()
        ->and(Semantica::hybrid('SKU-1', Post::class, 1, 0.8)[0]['model']->is($b))->toBeTrue();
});
it('keeps the current index through failure and replays edits on resume', function () {
    config(['semantica.auto_embed' => true, 'semantica.cache.enabled' => false]);
    $a = Post::create(['content' => 'alpha']);
    $b = Post::create(['content' => 'beta']);
    $c = Post::create(['content' => 'gamma']);
    $old = IndexManager::active(Post::class);
    $p = app(FakeProvider::class);
    $p->fail = 'beta';
    $args = ['model' => Post::class, '--chunk' => 1];
    expect(Artisan::call('semantica:reindex', $args))->toBe(1)
        ->and(IndexManager::active(Post::class)?->id)->toBe($old?->id)
        ->and(Semantica::search('alpha'))->toHaveCount(3);
    $a->update(['content' => 'other']);
    $c->delete();
    $p->fail = null;
    expect(Artisan::call('semantica:reindex', $args + ['--resume' => true]))->toBe(0)
        ->and(IndexManager::active(Post::class)?->id)->not->toBe($old?->id)
        ->and(Semantica::searchModels('other')->modelKeys())->toBe([$a->getKey()])
        ->and(Semantica::searchModels('alpha')->modelKeys())->toBe([$b->getKey()]);
    expect(Artisan::call('semantica:reindex', $args + ['--rollback' => true]))->toBe(0)
        ->and(IndexManager::active(Post::class)?->id)->toBe($old?->id);
    expect(Artisan::call('semantica:reindex', ['--all' => true, '--cleanup' => true]))->toBe(0)
        ->and(Embedding::count())->toBe(2);
});
it('never calls providers during dry run or unchanged incremental indexing', function () {
    $post = Post::create(['content' => 'word']);
    $args = ['model' => Post::class];
    $p = app(FakeProvider::class);
    config(['semantica.cache.enabled' => false]);
    expect(Artisan::call('semantica:index', $args + ['--dry-run' => true]))->toBe(0)->and($p->calls)->toBe(0)->and(Embedding::count())->toBe(0);
    foreach ([1, 2] as $i) {
        expect(Artisan::call('semantica:index', $args))->toBe(0);
    }
    expect($p->calls)->toBe(1);
    Post::whereKey($post->getKey())->delete();
    Artisan::call('semantica:index', $args);
    expect(Embedding::count())->toBe(0);
});
it('indexes after commit only and respects morph maps, deletes and restores', function () {
    Relation::morphMap(['posts' => Post::class]);
    config(['semantica.auto_embed' => true]);
    DB::beginTransaction();
    Post::create(['content' => 'rolled back']);
    DB::rollBack();
    expect(app(FakeProvider::class)->calls)->toBe(0);
    $post = Post::create(['content' => 'first']);
    expect($post->embedding()->firstOrFail()->embeddable_type)->toBe('posts');
    $post->delete();
    expect(Embedding::count())->toBe(0);
    $post->restore();
    expect(Embedding::count())->toBe(1);
    $post->update(['content' => ' ']);
    expect(Embedding::count())->toBe(0);
    Relation::morphMap([], false);
});
it('reloads current state for duplicated and delayed jobs', function () {
    config(['semantica.auto_embed' => true, 'semantica.queue' => 'vectors']);
    Bus::fake();
    $post = Post::create(['content' => 'original']);
    $post->update(['content' => 'other']);
    Bus::assertDispatched(SyncEmbedding::class, 2);
    $job = Bus::dispatched(SyncEmbedding::class)->first();
    $job->handle(app(IndexManager::class));
    $job->handle(app(IndexManager::class));
    expect(Embedding::count())->toBe(1)->and(Embedding::firstOrFail()->embedding)->toEqual([0, 1]);
    $post->forceDelete();
    $job->handle(app(IndexManager::class));
    expect(Embedding::count())->toBe(0);
});
it('supports Scout updates, filters, hybrid mode and pagination', function () {
    $a = Product::create(['content' => 'apple', 'tenant' => 2]);
    $b = Product::create(['content' => 'other SKU']);
    $c = Product::create(['content' => 'apple']);
    expect(Product::search('apple')->where('tenant', 1)->get()->modelKeys())->toBe([$c->getKey()])
        ->and(Product::search('SKU')->hybrid(3, 1)->take(1)->keys()->all())->toBe([$b->getKey()])
        ->and(Product::search('apple')->paginate(1)->total())->toBe(2);
    $a->delete();
    expect(Product::search('apple')->get())->toHaveCount(1);
});
it('migrates Synapse sources and generates text explicitly', function () {
    AnonymousAgent::fake(['short']);
    $story = Story::create(['content' => 'title']);
    Semantica::embed($story);
    expect(Story::query()->searchSimilar('title')->firstOrFail()->is($story))->toBeTrue()
        ->and($story->generateAppendableAttributes())->toBe(['summary' => 'short']);
});
it('runs against the selected database', function () {
    expect(DB::connection()->getDriverName())->toBe(getenv('SEMANTICA_TEST_DB') ?: 'sqlite');
});
if (getenv('SEMANTICA_TEST_DB') === 'pgsql') {
    it('ranks vectors natively with scoped candidates', function (string $driver) {
        config(['semantica.driver' => $driver]);
        $a = Post::create(['content' => 'word']);
        Semantica::embed($a);
        Semantica::embed(Post::create(['content' => 'other']));
        expect(Semantica::searchModels('word', Post::where('tenant', 1))->modelKeys())->toBe([$a->getKey()]);
        if ($driver === 'hnsw') {
            expect(DB::table('pg_indexes')->where('indexname', IndexManager::active(Post::class)?->indexName())->exists())->toBeTrue();
        }
    })->with(['pgvector', 'hnsw']);
}

class Document extends Model
{
    use HasEmbeddings;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}

it('rebuilds UUID and ULID records alongside integer models', function () {
    $keys = [(string) Str::uuid(), (string) Str::ulid()];
    foreach ($keys as $id) {
        Document::create(['id' => $id, 'content' => 'hello']);
    }
    expect(Artisan::call('semantica:reindex', ['model' => Document::class, '--chunk' => 1]))->toBe(0);
    Semantica::embed(Post::create(['content' => 'hello']));
    sort($keys, SORT_STRING);
    expect(Semantica::searchModels('hello', Document::class)->modelKeys())->toBe($keys)
        ->and(Semantica::search('hello'))->toHaveCount(3);
});

it('refuses overlapping builds and can abort without deleting live results', function () {
    $post = Post::create(['content' => 'current']);
    Semantica::embed($post);
    $args = ['model' => Post::class];
    config(['semantica.cache.enabled' => false]);
    app(FakeProvider::class)->fail = 'current';
    expect(Artisan::call('semantica:reindex', $args))->toBe(1);
    app(FakeProvider::class)->fail = null;
    expect(Artisan::call('semantica:reindex', $args))->toBe(1)
        ->and(Artisan::call('semantica:reindex', $args + ['--abort' => true]))->toBe(0)
        ->and(Semantica::search('current'))->toHaveCount(1);
});
it('rejects invalid commands', function () {
    expect(Artisan::call('semantica:index', ['model' => Post::class, '--chunk' => '-1']))->toBe(1)
        ->and(Artisan::call('semantica:reindex', ['model' => 'Missing']))->toBe(1);
});
if (getenv('SEMANTICA_TEST_DB') === 'pgsql') {
    it('switches from portable to native and back with string identifiers', function () {
        $id = (string) Str::uuid();
        $doc = Document::create(['id' => $id, 'content' => 'hello']);
        Semantica::embed($doc);
        config(['semantica.driver' => 'hnsw']);
        $args = ['model' => Document::class];
        expect(Artisan::call('semantica:reindex', $args))->toBe(0);
        expect(Semantica::searchModels('hello', Document::class)->modelKeys())->toBe([$id]);
        expect(Artisan::call('semantica:reindex', $args + ['--rollback' => true]))->toBe(0)
            ->and(Artisan::call('semantica:reindex', $args + ['--cleanup' => true]))->toBe(0)
            ->and(Semantica::searchModels('hello', Document::class)->modelKeys())->toBe([$id]);
    });
}
