<?php

namespace Dgtlss\Semantica\Traits;

use Dgtlss\Semantica\Facades\AIFactory;
use Dgtlss\Semantica\Facades\Semantica;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** @mixin Model */
trait HasAiFeatures
{
    use HasEmbeddings;

    /** @return list<string> */
    public function getEmbeddingFields(): array
    {
        $config = $this->aiEmbeddable ?? [];
        if (isset($config['source'])) {
            $config = [$config];
        }

        return array_values(array_filter(array_column($config, 'source'), 'is_string')) ?: ['content'];
    }

    /** @return array<string,string> */
    public function generateAppendableAttributes(): array
    {
        $content = $this->getAttribute($this->aiAppendableSource ?? 'content');
        $values = [];
        foreach ($this->aiAppendable ?? [] as $name => $prompt) {
            $values[$name] = AIFactory::generate(str_replace('{self}', (string) $content, $prompt));
        }

        return $values;
    }

    /** @param Builder<static> $query
     * @return Builder<static> */
    public function scopeSearchSimilar(Builder $query, string $searchQuery, int $count = 5): Builder
    {
        $ids = Semantica::searchModels($searchQuery, $query, $count)->modelKeys();
        $query->whereKey($ids)->reorder();
        if ($ids) {
            $query->inOrderOf($this->getQualifiedKeyName(), $ids);
        }

        return $query;
    }

    /** @return Collection<int,Model> */
    public function similarToSelf(int $count = 5): Collection
    {
        return Semantica::searchModels($this->getEmbeddingText(), $this->newQuery()->whereKeyNot($this->getKey()), $count);
    }
}
