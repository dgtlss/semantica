<?php

namespace Dgtlss\LaravelSemantica\Console;

use Dgtlss\LaravelSemantica\Services\EmbeddingService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class IndexCommand extends Command
{
    protected $signature = 'semantica:index {model : The model class to index} {--chunk=100 : Chunk size for processing}';

    protected $description = 'Generate embeddings for existing model records';

    public function handle(): int
    {
        $modelClass = $this->argument('model');
        if (!is_string($modelClass) || $modelClass === '') {
            $this->error('Model class must be a non-empty string.');
            return 1;
        }
        $chunkSize = (int) $this->option('chunk');

        if (!class_exists($modelClass)) {
            $this->error("Model class {$modelClass} does not exist.");
            return 1;
        }

        $model = new $modelClass;
        if (!$model instanceof Model) {
            $this->error("{$modelClass} is not an Eloquent model.");
            return 1;
        }

        $total = $modelClass::count();
        $this->info("Indexing {$total} records for {$modelClass}...");

        $progressBar = $this->output->createProgressBar($total);
        $progressBar->start();

        $embeddingService = app(EmbeddingService::class);

        $modelClass::chunk($chunkSize, function (iterable $models) use ($embeddingService, $progressBar, $chunkSize): void {
            $embeddingService->batchEmbed($models);
            $progressBar->advance($chunkSize);
        });

        $progressBar->finish();
        $this->newLine();
        $this->info('Indexing completed.');

        return 0;
    }
}