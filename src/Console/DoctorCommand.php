<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Services\Generation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DoctorCommand extends Command
{
    protected $signature = 'semantica:doctor {model?}';

    protected $description = 'Check storage, provider and legacy migration requirements offline';

    public function handle(): int
    {
        try {
            $service = app(EmbeddingService::class);
            $this->line(json_encode($service->profile(), JSON_THROW_ON_ERROR));
            $this->line('Queue: '.(config('semantica.queue') ?: 'inline').' / '.config('queue.default'));
            if (config('semantica.queue') && config('queue.default') === 'sync') {
                $this->warn('Queue connection runs synchronously.');
            }
            if (Schema::hasTable('embeddings') && Schema::hasColumns('embeddings', ['embeddable_type', 'embeddable_id', 'embedding'])) {
                foreach (DB::table('embeddings')->distinct()->pluck('embeddable_type') as $type) {
                    $q = DB::table('embeddings')->where('embeddable_type', $type);
                    $count = $q->count();
                    $duplicates = $count - (clone $q)->distinct()->count('embeddable_id');
                    $dimensions = [];
                    foreach ($q->select('embedding')->cursor() as $r) {
                        $dimensions[count((array) json_decode($r->embedding, true))] = true;
                    }
                    $this->line("Legacy $type: $count rows, $duplicates duplicates, dimensions ".implode(',', array_keys($dimensions)));
                }
            }
            if (is_string($name = $this->argument('model'))) {
                $this->line('Full rebuild candidates: '.self::modelCount((string) $name));
            }
            $this->line('Driver: '.Generation::create($service)->driver);
            foreach (['indexes', 'embeddings', 'changes', 'usage'] as $table) {
                if (! Schema::hasTable('semantica_'.$table)) {
                    throw new \RuntimeException('Publish and run Semantica migrations.');
                }
            }
            if (! Schema::hasColumns('semantica_embeddings', ['part', 'parts']) || ! Schema::hasColumn('semantica_usage', 'estimated')) {
                throw new \RuntimeException('Run semantica:install and migrate before indexing passages.');
            }
            foreach (DB::table('semantica_indexes')->get() as $entry) {
                $active = Generation::from($entry->active);
                $this->line($entry->type.' active: '.($active->driver ?? 'none').' / pending: '.($entry->building ? 'yes' : 'no').' / rollback: '.($entry->previous ? 'yes' : 'no'));
                if ($active && ($active->driver !== config('semantica.driver') || $active->profile != $service->profile())) {
                    $this->warn('Run semantica:reindex to activate changed settings.');
                }
            }
            $provider = config('semantica.provider');
            if (in_array($provider, ['openai', 'gemini'], true) && ! config("semantica.$provider.api_key")) {
                throw new \RuntimeException('Missing provider key.');
            }

            return 0;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }

    private static function modelCount(string $name): int
    {
        return IndexCommand::model($name)->newQuery()->count();
    }
}
