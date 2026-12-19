# Semantica for Laravel

Search Eloquent records by meaning, exact terms, or a weighted combination. Start with your existing database. Move ranking to PostgreSQL with pgvector when you need faster retrieval.

**Version 2 development branch** · PHP 8.4 or 8.5 · Laravel 12.62+ or 13.x

[Upgrade from v1 or Synapse](docs/upgrade.md) · [Benchmarks](docs/benchmarks.md) · [Changes](CHANGELOG.md)

## First search

For a local checkout, add a Composer path repository in your Laravel application. Adjust the path to match your machine.

```sh
composer config repositories.semantica path "$HOME/Packages/semantica"
composer require 'dgtlss/semantica:2.x-dev'
php artisan semantica:install
php artisan migrate
```

Set `OPENAI_API_KEY` in your application's environment or select a different provider below. Indexing sends the configured fields to that provider. Searches send the query text. Automatic indexing is disabled by default.

Use an existing model with saved records. The default field is `content`. To search a title and body together, add the trait and specify the fields.

```php
namespace App\Models;

use Dgtlss\Semantica\Traits\HasEmbeddings;
use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    use HasEmbeddings;

    public function getEmbeddingFields(): array
    {
        return ['title', 'body'];
    }
}
```

```sh
php artisan semantica:doctor 'App\Models\Post'
php artisan semantica:index 'App\Models\Post' --dry-run
php artisan semantica:index 'App\Models\Post'
```

In your controller or Tinker, use a model class or a filtered Eloquent query.

```php
use App\Models\Post;
use Dgtlss\Semantica\Facades\Semantica;

$hits = Semantica::search('repair a puncture', Post::class, limit: 5);
$posts = Semantica::searchModels('repair a puncture', Post::class);

$visible = Post::query()->where('tenant_id', $tenantId)->where('published', true);
$matches = Semantica::hybrid('valve XR-40', $visible, keywordWeight: 0.65);
```

`search` and `hybrid` return ranked arrays containing `model` and `similarity`. `searchModels` returns an Eloquent collection. The default limit is 10, capped at 100 for these methods. Exact search orders ties by model class and string key. Omit the second argument to search all active model types. Use explicit visibility filters in multi-tenant apps. Semantica respects Eloquent scopes but does not call authorization policies. Pass filters before ranking. Avoid projections, grouped results and pre-applied limits.

Cosine search defaults to a 0.7 threshold. Change `SEMANTICA_SIMILARITY_THRESHOLD` or pass `threshold`. Hybrid search combines the fraction of unique query terms present in the configured fields with nonnegative cosine similarity. Terms are case-insensitive and preserve hyphens and underscores. Weight 1 uses keywords alone on indexed rows with no query embedding. The default weight is 0.5. The hybrid threshold applies to the final score and defaults to zero, excluding zero scores.

## Passages and fluent queries

Add `embeddingOptions()` to a model using `HasEmbeddings`, or set `chunking` in the package config.

```php
public function embeddingOptions(): array
{
    return ['chunk_size' => 1000, 'overlap' => 150, 'strategy' => 'paragraph'];
}
```

The default is 8,000 characters with no overlap. Supported strategies are `paragraph`, `sentence`, `word` and `fixed`. Choose a positive size up to 8,000 and an overlap below the size. The index stores vectors and fingerprints. It reconstructs passage text from the model on retrieval. Reconcile after changing fields or boundaries. The best matching passage determines the parent score. Each parent appears once. Multi-passage hits include `passage` and a zero-based `part`. The `embedding()` relation returns the first vector.

```php
$hits = Post::semanticSearch('a sheltered walk')
    ->where('published', true)->threshold(0.75)->limit(10)->hits();

$posts = Post::hybridSearch('Edale trail')
    ->keywordWeight(0.35)->paginate(15);

$related = $post->similar()->where('published', true)->limit(5)->get();
$five = $post->similar(5);
```

Use `filter(fn ($query) => ...)` for custom constraints. Recommendations exclude the original model and compare stored passage vectors without generating a query embedding. Index the source first.

## Artisan tools

| Command | Behaviour |
| --- | --- |
| `semantica:install` | Publish missing migrations and config, preserving edits. Review settings and run `php artisan migrate`. |
| `semantica:search "a rainy walk" --interactive` | Explore scores, excerpts, latency and provider usage. Optional `--model`, `--threshold`, `--limit` and `--weight` flags. Empty input exits. |
| `semantica:estimate 'App\Models\Post'` | Estimate rebuild requests, tokens and cost offline before cache hits. |
| `semantica:stats` | List drivers, record and passage counts, rebuilds and rollback availability. |
| `semantica:health` | Check the corpus offline. A nonzero exit signals missing, stale or orphaned data, profile drift, a pending build or a failed check. |
| `semantica:prune --dry-run` | Preview missing source rows. Omit `--dry-run` to delete their active vectors. This checks physical existence without global scopes. |

The last three commands accept an optional model argument. The search playground reads model text and may invoke a paid provider.

## Providers and storage

| `SEMANTICA_PROVIDER` | Credentials or endpoint | Default model | Dimensions |
| --- | --- | --- | ---: |
| `openai` | `OPENAI_API_KEY` | `text-embedding-3-small` | 1536 |
| `gemini` | `GEMINI_API_KEY` | `gemini-embedding-2` | 768 |
| `ollama` | `OLLAMA_BASE_URL`, default `http://localhost:11434` | `nomic-embed-text` | 768 |

See [provider settings](config/semantica.php) for model and dimension overrides. Consult the [OpenAI](https://platform.openai.com/docs/api-reference/embeddings/create), [Gemini](https://ai.google.dev/gemini-api/docs/embeddings) and [Ollama](https://docs.ollama.com/api/embed) embedding APIs when selecting models. Ollama must have the model installed. Bind `Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface` for custom providers and assign a distinct provider name. Keep a custom provider compatible with its stored profile during migrations.

Text is stripped of HTML and whitespace is normalised. Invalid UTF-8 is rejected. Longer documents are split automatically. Individual queries and direct embedding requests are limited to 8,000 characters. Empty fields remove a record from the index. The string `0` is valid. Provider token limits still apply. Vectors must have finite numeric values, positive norm and the expected length. Transient failures get up to three attempts. Cache keys separate provider, model, dimensions, preprocessing version and text. `SEMANTICA_CACHE_ENABLED=false` disables embedding caching.

| `SEMANTICA_DRIVER` | When to use it |
| --- | --- |
| `json` | Default on SQLite, MySQL or PostgreSQL. Exact cosine search scans eligible data in chunks and retains the top results. |
| `pgvector` | PostgreSQL exact ranking. The database casts stored JSON text to vectors, filters candidates and ranks matches. |
| `hnsw` | PostgreSQL approximate nearest neighbours. Builds a partial HNSW expression index per generation. May miss matches or return fewer results, especially with selective filters. |

Enable the [pgvector extension](https://github.com/pgvector/pgvector) in the database before selecting a native driver. HNSW needs index creation privileges and supports up to 2,000 dimensions here. Exact pgvector supports up to 16,000. Hybrid ranking and Scout pagination scan the complete candidate set. Keep models and package tables on the same default connection. Integer, UUID and ULID keys and Laravel morph maps are supported.

### Compatible failover

Transient faults and rate limits are retried before using explicit `failover` entries. Both clients must have the same dimensions and a matching nonempty `space` setting. This is your assertion that they use the same embedding space and are approved to receive the same data.

For two deployments of the same model, set `space` to `primary-v1` in the existing `openai` settings and add the following to the config. Provide the replica API root, including the version path, and its own key. Set a price for each named provider when budgeting.

```php
'replica' => [
    'driver' => 'openai',
    'base_url' => env('REPLICA_URL'),
    'api_key' => env('REPLICA_KEY'),
    'model' => 'text-embedding-3-small',
    'dimensions' => 1536,
    'space' => 'primary-v1',
],
'failover' => ['openai' => ['replica']],
```

## Keeping the index current

- Call `Semantica::embed($post)` for a saved model. Configure `fields` by model class if you prefer to use no trait.
- For automatic updates use `HasEmbeddings` with `SEMANTICA_AUTO_EMBED=true`. Set `SEMANTICA_QUEUE=embeddings` and configure a non-sync queue connection to move work off the request path. Run `php artisan queue:work --queue=embeddings --timeout=150` with a longer retry interval. Without a queue name work runs inline after commit.
- Queued jobs reload the latest row by class and ID. Unchanged content skips generation. The trait handles deletes even when automatic updates are off. Restores reindex when automatic updates are enabled. Bulk SQL changes bypass model events.
- Run `semantica:index` to reconcile changes and missing rows. The command uses the model's global scopes. Run it in a context that sees the full intended corpus for that type. It treats invisible rows as removed. `--chunk=250` adjusts database batching. API calls are per changed record.
- Use a shared cache with atomic locks for workers and rebuilds. A rebuild takes a per-type lock with a 24-hour lease. After a hard process kill, check that the worker is gone before waiting for the lease to expire or releasing its specific lock. Schedule builds that fit within the lease.

### Rebuild and recovery

Use `semantica:reindex` after changing the driver, model, provider, dimensions or source fields. Leave the original credentials available. Existing generations continue to use their original built-in provider profiles. A rebuild needs additional space for a second copy and may incur provider charges.

```sh
php artisan semantica:reindex 'App\Models\Post' --chunk=100
php artisan semantica:doctor 'App\Models\Post'
```

Rows and checkpoints commit together. Semantica replays edits captured by index writes and switches generations after the build succeeds. Pause untracked writes or reconcile them afterward. `--all` processes registered types independently. Use one recovery option at a time.

| Flag | Effect |
| --- | --- |
| `--resume` | Continue a failed build at its last committed batch. |
| `--abort` | Discard the unfinished generation. |
| `--rollback` | Swap the active and previous snapshots. Reconcile newer edits with `semantica:index`. |
| `--cleanup` | Permanently remove the previous snapshot after verification, before another rebuild. |

## Optional integrations

**Scout** — Install `composer require 'laravel/scout:^11.11'`, set `SCOUT_DRIVER=semantica` and add `Laravel\Scout\Searchable`. Use Scout as the single automatic writer and keep `SEMANTICA_AUTO_EMBED=false`. Set Scout's `after_commit` option when using transactions. Configure Semantica fields as above. Scout supports semantic and hybrid queries, filters, keys, pagination and flushing the active index. Use relevance ordering and the default index. Trashed rows are excluded.

```php
Post::search('valve XR-40')->where('published', true)->hybrid(3, 1)->paginate(15);
```

**Usage** — Enable `SEMANTICA_USAGE=true` to store successful built-in provider calls, including queries. `php artisan semantica:usage --since=2026-01-01` groups them by provider, model and currency. Cache hits incur no request. Reports leave unavailable token counts and prices blank. Supply your own `pricing` entries in the published config. For example, a hypothetical rate of one GBP per million tokens is written as follows.

```php
'pricing' => [
    'openai:text-embedding-3-small' => ['per_million' => 1.00, 'currency' => 'GBP'],
],
```

These estimates exclude text generation and are only as accurate as supplied rates and provider usage. Store and rotate usage history according to your retention policy.

**Budgets** — Configure `budget` with `daily`, `monthly`, `currency`, `warnings` (whole percentages) and `action` (`pause` or `warn`). Limits default to null. Setting a limit enables usage tracking for built-in clients and requires matching prices. Shared cache locks coordinate reservations. Preflight estimates use four UTF-8 bytes per token. Reported counts replace estimates when available. Actual charges can exceed a limit, especially with retries or inaccurate token estimates. Audit outstanding estimates after a hard worker shutdown. Custom providers must implement their own accounting.

**Synapse** — See the [migration map](docs/upgrade.md#synapse) for source fields, similarity scopes, explicit augmentation and factory helpers.

## Events and fakes

Listen under `Dgtlss\Semantica\Events` for `EmbeddingGenerated`, `EmbeddingFailed`, `ModelEmbedded`, `ProviderFailedOver`, `SearchPerformed`, `ReindexCompleted`, `BudgetWarning` and `BudgetExceeded`.

Use a fresh test database. The fake enables synchronous automatic indexing, turns off embedding caching and never needs API credentials. Optionally provide text-to-vector fixtures or exceptions.

```php
Semantica::fake();
$post = Post::factory()->create(['body' => 'Edale']);
Semantica::assertEmbedded($post);
Semantica::assertNothingFailed();
```

## Development

Run `composer install`, `composer test`, `composer analyse` and `vendor/bin/pint --test`. Tests fake provider traffic. The [CI workflow](.github/workflows/tests.yml) uses disposable databases. See [benchmarks](docs/benchmarks.md) for reproduction commands.
