<?php

namespace Dgtlss\Semantica;

use Dgtlss\Semantica\Services\IndexManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;

final class SyncEmbedding implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param class-string<Model> $model */
    public function __construct(public string $model, public string|int $key) {}

    public function handle(IndexManager $manager): void
    {
        $model = new $this->model;
        $model->setAttribute($model->getKeyName(), $this->key);
        $manager->sync($model, reload: true);
    }
}
