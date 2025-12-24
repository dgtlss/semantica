<?php

namespace Dgtlss\LaravelSemantica\Console;

use Dgtlss\LaravelSemantica\Models\Embedding;
use Dgtlss\LaravelSemantica\Services\EmbeddingService;
use Illuminate\Console\Command;

class ReindexCommand extends Command
{
    protected $signature = 'semantica:reindex {model? : The model class to reindex} {--all : Reindex all models}';

    protected $description = 'Reindex embeddings for models';

    public function handle(): int
    {
        if ($this->option('all')) {
            $this->reindexAll();
        } else {
            $modelClass = $this->argument('model');
            if (!is_string($modelClass) || $modelClass === '') {
                $this->error('Please specify a model class or use --all option.');
                return 1;
            }
            $this->reindexModel($modelClass);
        }

        return 0;
    }

    protected function reindexAll(): void
    {
        $types = Embedding::distinct('embeddable_type')->pluck('embeddable_type');

        foreach ($types as $type) {
            $this->reindexModel($type);
        }
    }

    protected function reindexModel(string $modelClass): void
    {
        if (!class_exists($modelClass)) {
            $this->error("Model class {$modelClass} does not exist.");
            return;
        }

        $this->info("Reindexing {$modelClass}...");

        // Delete existing embeddings
        Embedding::where('embeddable_type', $modelClass)->delete();

        // Re-run index command
        $this->call('semantica:index', ['model' => $modelClass]);
    }
}