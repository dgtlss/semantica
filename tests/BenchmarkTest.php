<?php

use Dgtlss\Semantica\Services\IndexManager;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\Semantica\Services\SearchService;
use Dgtlss\Semantica\Tests\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);
if (getenv('SEMANTICA_BENCH')) {
    it('benchmarks retrieval separately from remote generation', function (int $n) {
        $fake = new class implements EmbeddingProviderInterface
        {
            public function getDimensions(): int
            {
                return 32;
            }

            public function getModel(): string
            {
                return 'bench';
            }

            public function generateEmbedding(string $text): array
            {
                return array_values(array_map(fn ($v) => ($v - 128) / 128, unpack('C*', hash('sha256', $text, true)) ?: []));
            }
        };
        app()->instance(EmbeddingProviderInterface::class, $fake);
        config(['semantica.batch_size' => 250, 'semantica.cache.enabled' => false]);
        for ($i = 0; $i < $n; $i += 250) {
            Post::insert(array_map(fn ($k) => ['content' => 'item '.$k], range($i + 1, $i + 250)));
        }
        $start = hrtime(true);
        expect(app(IndexManager::class)->rebuild(new Post, 250, 'build'))->toBe($n);
        $rebuild = (hrtime(true) - $start) / 1e9;
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ANALYZE semantica_embeddings');
            DB::statement('ANALYZE test_models');
        }
        $search = app(SearchService::class);
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $times = [];
        memory_reset_peak_usage();
        for ($i = 0; $i <= 20; $i++) {
            $queries = 0;
            $start = hrtime(true);
            $hits = $search->search('item '.$n, Post::where('tenant', 1), 10, 0.0);
            $times[] = (hrtime(true) - $start) / 1e6;
            expect($hits[0]['model']->getAttribute('content'))->toBe('item '.$n);
        }
        $retrievalQueries = $queries;
        $peak = memory_get_peak_usage(true);
        $cold = array_shift($times);
        if (config('semantica.driver') === 'hnsw') {
            $reference = $search->rank('item '.$n, Post::where('tenant', 1), 10, 0.0, 0.0, true)['hits'];
            $ids = fn ($matches) => array_map(fn ($hit) => $hit['model']->getKey(), $matches);
            fwrite(STDERR, 'Recall@10 '.count(array_intersect($ids($hits), $ids($reference)))."/10\n");
        }
        sort($times);
        fwrite(STDERR, sprintf("BENCH %d rebuild %.2f s first %.1f ms median %.1f p95 %.1f peak %.1f MiB SQL %d\n", $n, $rebuild, $cold, ($times[9] + $times[10]) / 2, $times[18], $peak / 1048576, $retrievalQueries));
    })->with([1000, 10000, 100000]);
}
