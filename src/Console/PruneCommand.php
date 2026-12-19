<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\IndexManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PruneCommand extends Command
{
    protected $signature = 'semantica:prune {model?} {--dry-run}';

    protected $description = 'Remove active vectors for physically deleted records';

    public function handle(IndexManager $manager): int
    {
        try {
            $name = $this->argument('model');
            $dry = (bool) $this->option('dry-run');
            $types = is_string($name) ? [$name] : DB::table('semantica_indexes')->pluck('type')->all();
            foreach ($types as $type) {
                $model = IndexCommand::model($type);
                $active = IndexManager::active($model->getMorphClass());
                if (! $active) {
                    continue;
                }
                $count = 0;
                foreach (Embedding::where('generation', $active->id)->where('part', 0)->lazyById(200)->chunk(200) as $batch) {
                    $ids = $batch->pluck('embeddable_id')->all();
                    $live = $model->newQueryWithoutScopes()->whereKey($ids)->pluck($model->getKeyName())->all();
                    foreach (array_diff($ids, $live) as $key) {
                        $stub = $model->newInstance()->setAttribute($model->getKeyName(), $key);
                        if ($dry || $manager->sync($stub, reload: true) === 'removed') {
                            $count++;
                        }
                    }
                }
                $this->line("$type · $count ".($dry ? 'would be removed' : 'removed'));
            }

            return 0;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }
}
