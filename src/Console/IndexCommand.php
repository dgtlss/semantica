<?php

namespace Dgtlss\Semantica\Console;

use Dgtlss\Semantica\Services\IndexManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use InvalidArgumentException;
use Throwable;

class IndexCommand extends Command
{
    protected $signature = 'semantica:index {model} {--chunk=} {--dry-run}';

    protected $description = 'Reconcile a model index with current records';

    public static function model(string $name): Model
    {
        $class = Relation::getMorphedModel($name) ?? $name;
        if (! is_subclass_of($class, Model::class)) {
            throw new InvalidArgumentException('Invalid model class.');
        }

        return new $class;
    }

    protected function chunkSize(): int
    {
        $n = filter_var($this->option('chunk') ?? config('semantica.batch_size'), FILTER_VALIDATE_INT);
        if (! $n || $n < 1) {
            throw new InvalidArgumentException('Expected positive chunk size.');
        }

        return $n;
    }

    public function handle(IndexManager $manager): int
    {
        try {
            if (! is_string($name = $this->argument('model'))) {
                return 1;
            }
            $counts = $manager->index(self::model($name), $this->chunkSize(), (bool) $this->option('dry-run'));
            $this->table(array_keys($counts), [array_values($counts)]);

            return $counts['failed'] ? 1 : 0;
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return 1;
        }
    }
}
