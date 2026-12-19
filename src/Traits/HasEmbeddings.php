<?php

namespace Dgtlss\Semantica\Traits;

use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\IndexManager;
use Dgtlss\Semantica\SyncEmbedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\Bus;

/** @mixin Model */
trait HasEmbeddings
{
    public static function bootHasEmbeddings(): void
    {
        $dispatch = static function (Model $model, bool $deleted = false): void {
            if (! $deleted && ! config('semantica.auto_embed')) {
                return;
            }
            $job = new SyncEmbedding($model::class, $model->getKey());
            $model->getConnection()->afterCommit(static function () use ($job) {
                $queue = config('semantica.queue');
                if ($queue) {
                    Bus::dispatch($job->onQueue($queue));
                } else {
                    Bus::dispatchSync($job);
                }
            });
        };
        static::saved($dispatch);
        static::deleted(static fn (Model $model) => $dispatch($model, true));
    }

    /** @return MorphOne<Embedding,$this> */
    public function embedding(): MorphOne
    {
        return $this->morphOne(Embedding::class, 'embeddable')->where('generation', IndexManager::active($this->getMorphClass())?->id);
    }

    /** @return list<string> */
    public function getEmbeddingFields(): array
    {
        return config('semantica.fields', [])[static::class] ?? ['content'];
    }

    public function getEmbeddingText(): string
    {
        return trim(implode(' ', array_map(fn ($field) => $this->getAttribute($field), $this->getEmbeddingFields())));
    }
}
