<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Services\Passages;
use Dgtlss\Semantica\Services\SearchService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Throwable;

class SearchCommand extends Command
{
    protected $signature = 'semantica:search {query?} {--model=} {--limit=10} {--threshold=} {--weight=} {--interactive}';

    protected $description = 'Explore ranked passages. Use --weight=0.5 for hybrid ranking';

    public function handle(SearchService $search): int
    {
        $query = $this->argument('query');
        $loop = (bool) $this->option('interactive');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if (! $limit || $limit < 1 || $limit > 100) {
            return 1;
        }
        foreach (['threshold', 'weight'] as $name) {
            $v = $this->option($name);
            if ($v !== null && (! is_numeric($v) || $v < 0 || $v > 1)) {
                return 1;
            }
        }
        $model = $this->option('model');
        $weight = $this->option('weight');
        $min = $this->option('threshold');
        do {
            if (! $query && $query !== '0') {
                $query = $this->ask('Search text (empty to exit)');
            }
            if (! is_string($query) || trim($query) === '') {
                return 0;
            }
            try {
                $start = hrtime(true);
                $hits = $search->rank($query, is_string($model) ? $model : null, $limit, $min === null ? ($weight === null ? null : 0) : (float) $min, (float) $weight)['hits'];
                $ms = (hrtime(true) - $start) / 1e6;
                $rows = [];
                foreach ($hits as $hit) {
                    $m = $hit['model'];
                    $passage = $hit['passage'] ?? Passages::split($m)[0] ?? '';
                    $rows[] = [$m->getMorphClass(), $m->getKey(), sprintf('%.4f', $hit['similarity']), ($hit['part'] ?? 0) + 1, Str::limit($passage, 90)];
                }
                $this->table(['Model', 'Key', 'Score', 'Part', 'Passage'], $rows);
                $this->line(sprintf('%d matches in %.1f ms · %s', count($rows), $ms, $search->lastUsage()));
            } catch (Throwable $e) {
                $this->error($e->getMessage());
                if (! $loop) {
                    return 1;
                }
            }
            $query = null;
        } while ($loop);

        return 0;
    }
}
