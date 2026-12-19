# Moving to Semantica 2

## From an earlier v2 checkout

Run `php artisan semantica:install` and `php artisan migrate`. Merge new keys from the default configuration, then restart workers. The additional migration retains existing vectors as single passages. Run `semantica:index` per model to apply chunk boundaries to existing content. A schema rollback requires removing multi-passage data first, including retained snapshots. Keep backups.

## From Semantica 1

1. **Prepare.** Back up the database, published configuration and previous deployment. Upgrade to PHP 8.4+ and Laravel 12.62+ or 13. Keep v1 serving on its previous release while preparing v2 separately. Budget for fresh embeddings and storage for both versions.
2. **Install.** In a separate build directory, run `composer require 'dgtlss/semantica:^2.0'` and `php artisan semantica:install`. Compare your existing `config/semantica.php` to the new defaults. Merge it by hand to preserve custom fields and credentials. Check that both Semantica migrations were published once. Inspect `php artisan migrate --pretend` before migrating a shared database. Run `php artisan migrate` after reviewing the SQL. The four new `semantica_*` tables leave `embeddings` in place.
3. **Inspect.** Run `php artisan semantica:doctor 'App\Models\Post'` for each type. It reads legacy dimensions, duplicates and source counts without calling an embedding provider. Fix missing keys, driver prerequisites and model aliases first. Chunking may produce several passages per record. Use `semantica:estimate` to plan provider costs.
4. **Backfill.** Run `php artisan semantica:index 'App\Models\Post' --dry-run` and review the count. Use `php artisan semantica:reindex 'App\Models\Post'` to build a fresh index with checkpoints. Use `--resume` after a failure. V1 vectors have no reliable freshness fingerprint, so v2 rebuilds from current source fields. Do this per model. `--all` only sees types already registered in v2.
5. **Cut over.** Pause writes and drain old jobs. Run `semantica:index` on each type to reconcile updates since the backfill. Compare expected nonempty records, sample result IDs, scope filters and deleted records. Switch application and workers together, refresh cached configuration, exercise create, update and delete, then resume writes.
6. **Roll back.** Pause writes, stop v2 workers, restore the v1 deployment with its original config and retained table, then reconcile records changed since cutover using the v1 application. Check sample reads before reopening traffic. The v2 `--rollback` flag switches only between v2 snapshots. Retain the legacy data until the rollback window closes.

### Breaking changes

- The package drops Laravel 11 and the unsupported Anthropic embedding placeholder. Gemini's default model and the Ollama endpoint have changed. Recheck configured dimensions.
- The v2 table, per-generation identity and cache keys replace the old storage layout. Replace direct calls to `Embedding::findSimilar` with the facade. Model types use Laravel morph aliases where configured.
- Only cosine similarity is supported. Malformed vectors and oversize input now fail explicitly. Clearing all configured text removes the stored vector.
- `semantica:index` reconciles the active profile. `semantica:reindex` creates a replacement. Review the recovery options before cleaning up old data.

## Synapse

Use the same backfill and cutover procedure. Leave original vector columns in place for rollback. Semantica reads source text and writes its own tables. No Synapse repository, release or column is removed automatically.

| Synapse API | Semantica 2 |
| --- | --- |
| `Dgtlss\Synapse\Traits\HasAiFeatures` | Replace the import with `Dgtlss\Semantica\Traits\HasAiFeatures`. Remove the old trait before enabling automatic updates. |
| `$aiEmbeddable` | Flat and nested source declarations are accepted. Multiple sources become one text per record, in declaration order. Old `column` names are ignored. |
| `Post::query()->searchSimilar('query', 5)` | Retained as a ranked Eloquent scope. Apply visibility filters before the scope. |
| Instance similarity | `$post->similarToSelf(5)` returns a collection excluding the source row. |
| `Synapse::generateEmbedding` | `Semantica::generateEmbedding($text)` uses the configured embedding profile. |
| `$aiAppendable` and `$aiAppendableSource` | `$post->generateAppendableAttributes()` explicitly returns the generated key/value array. Reading a record never triggers text generation. |
| `AIFactory::generate` and completions | Import `Dgtlss\Semantica\Facades\AIFactory` or use `Semantica::generateCompletion($prompt, $options)`. Install `laravel/ai:^1.6` and configure its text provider. Options include `provider` and `model`. |

If the application relies on separate rankings per vector column, migrate those searches to separate models or keep those paths on Synapse until the combined representation has been evaluated. Test against real relevance examples before retiring previous integrations.
