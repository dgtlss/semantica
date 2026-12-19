# Retrieval benchmarks

Local run on 19 December 2026. Apple M5, PHP 8.5.14, Laravel 13.48, SQLite in memory and PostgreSQL 17 with pgvector in Docker. The tables show one run on synthetic data. They measure retrieval overhead and illustrate the trade-off between speed and recall. Production models, longer vectors, filters and hardware can change these results substantially.

| Driver | Rows | Rebuild (s) | First (ms) | Median (ms) | p95 (ms) | Peak PHP (MiB) | SQL calls | Recall@10 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| SQLite JSON | 1,000 | 0.03 | 15.9 | 15.6 | 15.8 | 38.5 | 10 | Exact |
| SQLite JSON | 10,000 | 0.20 | 157.0 | 154.8 | 163.4 | 42.5 | 82 | Exact |
| SQLite JSON | 100,000 | 2.16 | 1593.3 | 1732.8 | 1779.2 | 42.5 | 802 | Exact |
| pgvector | 1,000 | 0.08 | 6.5 | 4.9 | 6.1 | 38.5 | 3 | Exact |
| pgvector | 10,000 | 0.44 | 35.9 | 35.8 | 37.5 | 42.5 | 3 | Exact |
| pgvector | 100,000 | 5.69 | 136.7 | 142.0 | 156.0 | 42.5 | 3 | Exact |
| HNSW | 1,000 | 0.15 | 2.4 | 1.4 | 1.6 | 38.5 | 3 | 10/10 |
| HNSW | 10,000 | 1.38 | 4.5 | 2.4 | 3.7 | 42.5 | 3 | 9/10 |
| HNSW | 100,000 | 14.64 | 3.4 | 2.3 | 3.7 | 42.5 | 3 | 10/10 |

## Method

The [benchmark](../tests/BenchmarkTest.php) creates deterministic 32-dimensional vectors locally, with embedding caching off. Records have distinct content, a single tenant and no deletions. The query matches the last inserted record. Each search returns ten results at threshold zero. The test checks the top result, then compares the final HNSW result set with an exhaustive ranking on the same data. Recall represents **one query per dataset size**. It cannot predict recall on your application.

Each case measures the first search after rebuilding, then 20 warm repetitions. The database and OS caches are left intact. Median and nearest-rank p95 exclude the first request. Rebuild time includes index construction, excludes fixture creation and PostgreSQL statistics collection, and includes no network calls to embedding providers. Peak allocated PHP memory includes the test runner and excludes database memory. SQL calls count one retrieval, including candidate filtering and model hydration.

The JSON driver uses 250-row chunks. It scans all vectors, so response time grows with the corpus. Exact PostgreSQL retrieval still computes distances across eligible rows. HNSW trades build time and possible recall loss for faster approximate retrieval. Evaluate multiple representative queries and restrictive tenant filters before selecting it.

## Reproduce

After `composer install`, run the SQLite benchmark separately from the normal suite.

```sh
SEMANTICA_BENCH=1 vendor/bin/pest tests/BenchmarkTest.php
```

Use only an isolated, disposable PostgreSQL database called `semantica` with the `vector` extension enabled. The tests refresh the database and can drop tables. Adjust the port and password for the local PostgreSQL service.

```sh
export SEMANTICA_TEST_DB=pgsql SEMANTICA_TEST_PORT=5432
export SEMANTICA_TEST_PASSWORD=testing
SEMANTICA_BENCH=1 SEMANTICA_DRIVER=pgvector vendor/bin/pest tests/BenchmarkTest.php
SEMANTICA_BENCH=1 SEMANTICA_DRIVER=hnsw vendor/bin/pest tests/BenchmarkTest.php
```
