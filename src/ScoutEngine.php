<?php

namespace Dgtlss\Semantica;

use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\IndexManager;
use Dgtlss\Semantica\Services\SearchService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Laravel\Scout\Builder;
use Laravel\Scout\Contracts\SupportsSemanticSearch;
use Laravel\Scout\Engines\CollectionEngine;

final class ScoutEngine extends CollectionEngine implements SupportsSemanticSearch
{
    /** @param Collection<int,Model> $models */
    public function update($models): void
    {
        foreach ($models as $model) {
            app(IndexManager::class)->sync($model, reload: true);
        }
    }

    /** @param Collection<int,Model> $models */
    public function delete($models): void
    {
        foreach ($models as $model) {
            app(IndexManager::class)->sync($model, remove: true);
        }
    }

    public function flush($model): void
    {
        $active = IndexManager::active($model->getMorphClass());
        if ($active) {
            Embedding::where('generation', $active->id)->delete();
        }
    }

    /** @param Builder<Model> $builder
     * @return array<string,mixed> */
    public function search(Builder $builder): array
    {
        return $this->paginate($builder, $builder->limit ?? PHP_INT_MAX, 1);
    }

    /** @param Builder<Model> $builder
     * @return array<string,mixed> */
    public function paginate(Builder $builder, $perPage, $page): array
    {
        if ($builder->orders || $builder->index || $builder->options) {
            throw new InvalidArgumentException('Semantica supports relevance order and the model index only.');
        }
        $scope = $builder->model->newQuery();
        foreach ($builder->wheres as $where) {
            if ($where['field'] === '__soft_deleted') {
                if ($where['value']) {
                    throw new InvalidArgumentException('Trashed records are not indexed.');
                }

                continue;
            }
            $scope->where($where['field'], $where['operator'], $where['value']);
        }
        foreach ($builder->whereIns as $field => $values) {
            $scope->whereIn($field, $values);
        }
        foreach ($builder->whereNotIns as $field => $values) {
            $scope->whereNotIn($field, $values);
        }
        if ($builder->callback) {
            ($builder->callback)($scope, $builder, $builder->query);
        }
        if ($builder->queryCallback) {
            ($builder->queryCallback)($scope);
        }
        $mix = $builder->hybridSearch;
        $weight = $mix ? $mix['text_weight'] / ($mix['text_weight'] + $mix['semantic_weight']) : 0;
        $result = app(SearchService::class)->rank($builder->query, $scope, $perPage * $page, $builder->minimumSimilarity ?? ($mix ? 0 : null), $weight, true);

        return ['results' => array_column(array_slice($result['hits'], ($page - 1) * $perPage, $perPage), 'model'), 'total' => $result['total']];
    }
}
