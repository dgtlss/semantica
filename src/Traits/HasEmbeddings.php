<?php

namespace Dgtlss\LaravelSemantica\Traits;

use Dgtlss\LaravelSemantica\Models\Embedding;
use Dgtlss\LaravelSemantica\Services\EmbeddingService;

// @phpstan-ignore trait.unused
trait HasEmbeddings
{
    public static function bootHasEmbeddings(): void
    {
        static::saved(function (\Illuminate\Database\Eloquent\Model $model): void {
            if (config('semantica.auto_embed', true)) {
                app(EmbeddingService::class)->embed($model);
            }
        });

        static::deleted(function ($model): void {
            Embedding::where('embeddable_type', get_class($model))
                ->where('embeddable_id', $model->getKey())
                ->delete();
        });
    }

    /**
     * Get the embedding for this model.
     */
    public function embedding()
    {
        return $this->morphOne(Embedding::class, 'embeddable');
    }

    /**
     * Get the fields to use for embedding.
     */
    public function getEmbeddingFields(): array
    {
        return config('semantica.fields.' . get_class($this), ['content']);
    }

    /**
     * Get the text content for embedding.
     */
    public function getEmbeddingText(): string
    {
        $fields = $this->getEmbeddingFields();
        $text = '';

        foreach ($fields as $field) {
            if (isset($this->$field)) {
                $text .= $this->$field . ' ';
            }
        }

        return trim($text);
    }
}