<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Services\Generation;
use Dgtlss\Semantica\Services\IndexManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class StatsCommand extends Command
{
    protected $signature = 'semantica:stats {model?}';

    protected $description = 'Show active records, passages and rebuild status';

    public function handle(): int
    {
        $name = $this->argument('model');
        $query = is_string($name) ? IndexManager::state(IndexCommand::model($name)->getMorphClass()) : DB::table('semantica_indexes');
        $rows = [];
        foreach ($query->get() as $row) {
            $active = Generation::from($row->active);
            $vectors = DB::table('semantica_embeddings')->where('generation', $active->id ?? null);
            $rows[] = [$row->type, $active->driver ?? '-', $active->profile['model'] ?? '-', (clone $vectors)->where('part', 0)->count(), $vectors->count(), $row->building ? 'pending' : 'idle', $row->previous ? 'yes' : 'no'];
        }
        $this->table(['Type', 'Driver', 'Model', 'Records', 'Passages', 'Build', 'Rollback'], $rows);

        return 0;
    }
}
