# Semantica 2.0 release plan

Original scope · 18 December 2026 · Baseline [v1.0.0](https://github.com/dgtlss/semantica/tree/v1.0.0)

**Implementation update, 19 December 2026** — The local v2 branch includes M1–M5 and the follow-up features. M6 has been exercised locally with disposable databases, provider doubles and clean Laravel applications. Hosted CI, a deployment rehearsal on application data and release publication remain separate. The checklist below records the original criteria. For current behaviour and limits, see the [README](../README.md), [upgrade guide](upgrade.md) and [benchmark results](benchmarks.md).

**Goal** — A Laravel developer can index existing Eloquent models, find the best eligible results across the entire dataset and rebuild the index without losing the last working version. A small app can start on SQLite and move to PostgreSQL without rewriting its search calls.

Laravel already provides [vector queries](https://laravel.com/docs/13.x/search) and [embedding generation](https://laravel.com/docs/13.x/ai-sdk#embeddings). Semantica should own the work around those operations, especially keeping an index current, respecting Eloquent scopes and recovering from failures. Evaluate the Laravel AI SDK behind the existing provider interface before adding another HTTP client. Keep the core usable without an SDK dependency.

## Evidence from v1.0.0

A clean development install fails because the lockfile contains Pest 2 and Rector 2 while the manifest requests Pest 4 and Rector 3. Composer could not resolve stable Rector 3. This concerns the package's development setup. Consumer installs need a separate smoke test.

In disposable copies on PHP 8.5.14 with SQLite, the three existing tests passed unchanged on Laravel 12.77 / Testbench 10 and Laravel 13.48 / Testbench 11 after adjusting dependencies, using stable releases and Rector 2. Three additional probes failed on both stacks. Recreate these as permanent tests.

| Reproduction | Observed in v1 | Required in v2 |
| --- | --- | --- |
| Insert 10,000 vectors [0,1] and a final [1,0]. Search for [1,0] at 0.9 with limit 1. | [Embedding](https://github.com/dgtlss/semantica/blob/v1.0.0/src/Models/Embedding.php) loads all rows, then discards the last one. No match. | Return record 10,001 first with score 1. |
| Embed identical text with two fake models returning different two-dimensional vectors. | [EmbeddingService](https://github.com/dgtlss/semantica/blob/v1.0.0/src/Services/EmbeddingService.php) returns the first model's cached answer for the second. | Obtain each model's own vector. A repeat on the same model hits cache. |
| Seed one searchable record. Make the first batch throw during a rebuild. | [ReindexCommand](https://github.com/dgtlss/semantica/blob/v1.0.0/src/Console/ReindexCommand.php) deletes the only row before the failure. | Return a non-zero exit code and keep the original result searchable. |

## Delivery order

Each milestone can land independently on a v2 branch. M4 and M5 can proceed independently once M3 is complete. Command flags below are proposals.

### M1 · Restore a reproducible build

- [x] Keep the current PHP 8.4 minimum. Target PHP 8.4 and 8.5 with Laravel 12 and 13. Drop Laravel 11 for v2. Pair Testbench 10 and 11 with the corresponding framework majors.
- [x] Remove the hard-coded Composer version, use stable dependencies, align Pest 4 and Rector 2, regenerate the lockfile and check the Rector configuration. Add CI for Composer validation, Pest and PHPStan. Test both the lockfile and fresh dependency resolution.
- [x] Exercise auto-discovery, config publication, migration, manual embedding and both search calls from a clean Laravel app using a fake provider. Move the test model migration under tests.
- [x] Preserve the three probes above as named regression cases. Mark outstanding failures explicitly until M2–M4, then require zero skips for release.

**Exit** — A fresh clone installs and runs all existing tests across the matrix. The README quick start works without a live key in the test app.

### M2 · Make embeddings comparable

- [x] Identify each embedding profile by provider, model, output dimensions and preprocessing version. Include the profile in cache keys and stored index metadata. Refuse incompatible queries with an actionable rebuild message. A changed model with the same dimensions still requires a new profile.
- [x] Validate vector length, finite numeric values and non-zero norm. Handle empty content, the string `0`, multibyte text and oversized inputs explicitly. Replace silent byte truncation with a documented policy.
- [x] Keep OpenAI, Gemini and Ollama. Verify default models, endpoints, dimensions and error handling with provider fixtures. Remove the always-throwing Anthropic option and explain the change. Use bounded retries for transient errors and omit keys, raw responses and input text from logs.
- [x] Document cosine similarity only. Wire up the documented threshold setting. Distinguish cached embeddings from cached search results and chunked iteration from provider batching.

**Exit** — The cache probe passes. Invalid provider responses never replace a valid vector. Tests need no external network access.

### M3 · Search every eligible record

- [x] Keep `HasEmbeddings`, `Semantica::embed()`, `search()` and `searchModels()` with their current call signatures, named arguments and result shapes. Retain the default threshold of 0.7 and limit of 10.
- [x] Separate vector storage and ranking from provider calls. Start with portable JSON storage on SQLite, MySQL and PostgreSQL. Use a new package-owned table with a unique key per generation, morph type and model ID. Support morph aliases and integer, UUID and ULID keys.
- [x] Scan by stable ID in chunks, retaining only the best requested matches. Sort by descending cosine score, then a stable tie-breaker. Apply model type, global scopes and caller filters before taking the final limit. Support an Eloquent query for tenant and publication filters. Batch-load models by type and preserve rank.
- [x] Test the 10,001-row case, ties, exact threshold boundaries, multiple model types, missing models and tenant boundaries. Put hidden rows ahead of visible matches and assert the requested page still fills.

**Exit** — Results agree with an exhaustive reference sort. At fixed chunk size and limit, memory stays bounded as row count grows. Query counts scale with chunks and model types instead of individual results.

### M4 · Keep the index current and recoverable

- [x] Keep automatic indexing off by default. When enabled, dispatch after commit, support synchronous execution and queued jobs, reload current model state and skip unchanged text using a content fingerprint. Ignore stale jobs. Handle cleared content, deletes, soft deletes and restores. Document how to reconcile bulk updates that bypass model events.
- [x] Make `semantica:index` incremental and repeatable. Validate options, use keyset pagination, count actual records and report inserted, unchanged, removed and failed rows. Add `--dry-run` with no writes or provider calls.
- [x] Make `semantica:reindex` build a separate generation, checkpoint progress and support `--resume`. Keep the old generation and its query profile active until verification succeeds. Capture edits and deletes during the build, replay pending changes and switch atomically under a short lock. Reject overlapping rebuilds for the same target.
- [x] Preserve `--all`, propagate failures to the process exit code and show progress per model. Retain the prior generation for explicit rollback. Document storage overhead and make cleanup a separate action.

**Exit** — Simulate an outage mid-build, retry, concurrent updates, a deletion, duplicated jobs and a database rollback. No stale result reappears. An unchanged second index makes zero embedding calls. A failed rebuild leaves the live search intact.

### M5 · Add optional PostgreSQL vector search

- [x] Use pgvector for database-side cosine ranking with the same filters, scores and tie-breaking as JSON. Check extension availability and dimensions before writing. Keep exact search as the reference implementation. Defer approximate indexes until recall can be measured.
- [x] Run shared tests against a real PostgreSQL service. Compare ranked IDs on fixed fixtures, allowing a documented floating-point tolerance for scores. Test missing extension and unsupported dimensions.
- [x] Benchmark 1k, 10k and 100k records with fixed dimensions and filters. Publish dataset, hardware, cold and warm latency, p95, peak PHP memory, SQL count and rebuild duration. Measure retrieval separately from provider latency. Document the full-scan cost of the portable driver.

**Exit** — Both drivers pass the same contract tests. Developers can switch storage through a verified rebuild without changing application search calls.

## M6 · Upgrade rehearsal and release

1. **Inspect** — Back up v1 data and config. Run a proposed `semantica:doctor` to identify model types, duplicate rows, dimensions, provider settings, driver prerequisites and queue configuration. Report estimated records requiring new embeddings before any paid calls.
2. **Prepare** — Upgrade the application framework first as needed. Compare published config with v2 defaults. Install additive migrations separately from the original v1 migration. Keep the old table and configuration intact.
3. **Backfill** — Build from source models. Only reuse vectors when provenance, dimensions and source freshness can be verified. V1 lacks a content fingerprint, so plan for a full rebuild by default. Allow the operator to pause and resume. Keep v1 serving until cutover using a separate build process and reconcile changes before switching.
4. **Verify and switch** — Compare eligible counts, sample queries, tenant filters and failed records. Briefly pause writes for final reconciliation if v1 cannot record concurrent changes. Switch the application and workers together. Smoke-test indexing, search and deletion.
5. **Roll back if needed** — Restore the previous application, workers and configuration, reconcile writes since cutover against the retained v1 table and repeat smoke tests. Rehearse this on a populated fixture before publishing.
6. **Ship** — Require green CI, fresh-install and v1-upgrade tests, the three regression cases passing, benchmark results, a tested quick start, an upgrade guide and a changelog listing breaking changes. Test a release candidate in a consuming app before tagging v2.0.0.

## Follow-up features included in v2

| Candidate | When to prioritise it |
| --- | --- |
| Hybrid keyword and vector ranking | A relevance fixture shows exact terms, names or SKUs are missed. Compare against both single-mode baselines. |
| Scout adapter | A consuming app needs Scout's interface. Keep the adapter optional and reuse the same indexing lifecycle. |
| Usage and cost reports | Expose provider-reported usage first. Estimate spend only with explicit pricing and currency. |
| Synapse consolidation | Inventory public APIs and users, then publish a migration map before proposing any retirement. |

The development dependency changes are kept in a separate commit. The SDK is optional for text generation. The built-in embedding adapters remain usable on their own. The [Synapse migration map](upgrade.md#synapse) describes behaviour changes and the remaining differences for applications with multiple vector columns.
