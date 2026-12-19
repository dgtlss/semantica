<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\IndexManager;
use Dgtlss\Semantica\Services\Passages;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthCommand extends Command
{
    protected $signature = 'semantica:health {model?}';

    protected $description = 'Check active profiles, missing vectors, stale content and orphans offline';

    public function handle(EmbeddingService $service): int
    {
        try {
            $name = $this->argument('model');
            $types = is_string($name) ? [$name] : DB::table('semantica_indexes')->pluck('type')->all();
            if (! $types) {
                $this->warn('No active indexes.');

                return 1;
            }
            $bad = false;
            foreach ($types as $type) {
                $model = IndexCommand::model($type);
                $alias = $model->getMorphClass();
                $g = IndexManager::active($alias);
                if (! $g) {
                    $this->error("No active index for $type");
                    $bad = true;

                    continue;
                }
                $g->verify();
                $pending = IndexManager::state($alias)->value('building') !== null;
                $changed = $g->profile != $service->profile() || $g->driver !== config('semantica.driver');
                $missing = $stale = $seen = 0;
                $rows = Embedding::where('generation', $g->id);
                foreach ($model->newQuery()->lazyById(200)->chunk(200) as $batch) {
                    $index = (clone $rows)->whereIn('embeddable_id', $batch->map(fn ($m) => $m->getKey())->all())->orderBy('part')->get()->groupBy('embeddable_id');
                    foreach ($batch as $record) {
                        $expected = array_map(fn ($text) => hash('sha256', $text), Passages::split($record));
                        $actual = $index->get($record->getKey());
                        if (! $actual) {
                            if ($expected) {
                                $missing++;
                            }

                            continue;
                        }
                        $seen++;
                        if ($actual->pluck('fingerprint')->all() !== $expected) {
                            $stale++;
                        }
                        foreach ($actual as $row) {
                            Embedding::norm($row->embedding, $g->profile['dimensions']);
                        }
                    }
                }
                $orphans = (clone $rows)->distinct()->count('embeddable_id') - $seen;
                $this->line("$type · $missing missing · $stale stale · $orphans unmatched".($pending ? ' · pending rebuild' : '').($changed ? ' · changed profile' : ''));
                if ($pending || $changed || $missing || $stale || $orphans) {
                    $bad = true;
                }
            }

            return $bad ? 1 : 0;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }
}
