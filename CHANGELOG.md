# Changelog

## 2.0.0 — Unreleased

- Added document passages, fluent queries, stored-vector recommendations and pagination.
- Added install, search, estimate, stats, health and prune commands, events, fakes, estimated spending limits and opt-in compatible failover.
- Added a migration for passage identity and usage reservations. Run the installer and migrate when upgrading an existing v2 checkout.

- Added filtered, multi-model search with bounded exact ranking, hybrid keyword scoring and optional pgvector and HNSW retrieval.
- Added generation-based rebuilds, durable batch checkpoints, replay of concurrent index writes, rollback and cleanup.
- Added incremental indexing, after-commit queue support, profile-specific caching, provider validation, diagnostics and optional usage estimates.
- Included the planned follow-up features in this branch, including optional Scout and Synapse migration helpers.
- Changed PHP and Laravel requirements, storage, provider defaults and validation. Follow the [upgrade guide](docs/upgrade.md) before deploying.

## 1.0.0

Initial release with Eloquent embeddings and semantic search.
