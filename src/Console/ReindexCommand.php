<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Services\IndexManager;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReindexCommand extends IndexCommand
{
    protected $signature = 'semantica:reindex {model?} {--all} {--chunk=} {--resume} {--abort} {--rollback} {--cleanup}';

    protected $description = 'Build and activate a replacement index, or manage existing generations';

    public function handle(IndexManager $manager): int
    {
        $model = $this->argument('model');
        $actions = array_values(array_filter(['resume', 'abort', 'rollback', 'cleanup'], fn ($flag) => (bool) $this->option($flag)));
        if ((bool) $model === (bool) $this->option('all') || count($actions) > 1) {
            $this->error('Specify one model or --all and at most one action.');

            return 1;
        }
        $types = $model ? [$model] : DB::table('semantica_indexes')->pluck('type')->all();
        $status = 0;
        foreach ($types as $name) {
            try {
                $action = $actions[0] ?? 'build';
                $count = $manager->rebuild(self::model($name), $this->chunkSize(), $action);
                $this->info("$name $action complete ($count records processed)");
            } catch (Throwable $e) {

                $this->error($name.' '.$e->getMessage());
                $status = 1;
            }
        }

        return $status;
    }
}
