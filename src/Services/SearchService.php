<?php

namespace Dgtlss\Semantica\Services;

use Dgtlss\Semantica\Facades\AIFactory;
use Dgtlss\Semantica\Models\Embedding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * @phpstan-type Hit array{model:Model,similarity:float}
 */
class SearchService
{
    public function __construct(private EmbeddingService $embeddingService) {}

    /** @return array<float> */
    public function generateEmbedding(string $text): array
    {
        return $this->embeddingService->generateEmbedding($text);
    }

    /** @param array{provider?:string,model?:string} $options */
    public function generateCompletion(string $prompt, array $options = []): string
    {
        return AIFactory::generate($prompt, $options);
    }

    public function embed(Model $model): void
    {
        $this->embeddingService->embed($model);
    }

    /** @param Builder<covariant Model>|string|null $modelType
     * @return list<Hit> */
    public function search(string $query, string|Builder|null $modelType = null, int $limit = 10, ?float $threshold = null): array
    {
        return $this->rank($query, $modelType, max(1, min(100, $limit)), $threshold)['hits'];
    }

    /** @param Builder<covariant Model>|string|null $modelType
     * @return list<Hit> */
    public function hybrid(string $query, string|Builder|null $modelType = null, int $limit = 10, float $keywordWeight = 0.5, float $threshold = 0.0): array
    {
        return $this->rank($query, $modelType, max(1, min(100, $limit)), $threshold, $keywordWeight)['hits'];
    }

    /** @param Builder<covariant Model>|string|null $modelType
     * @return Collection<int,Model> */
    public function searchModels(string $query, string|Builder|null $modelType = null, int $limit = 10, ?float $threshold = null): Collection
    {
        return new Collection(array_column($this->search($query, $modelType, $limit, $threshold), 'model'));
    }

    /** @param Builder<covariant Model>|string|null $modelType
     * @return array{hits:list<Hit>,total:int} */
    public function rank(string $query, string|Builder|null $modelType, int $limit, ?float $threshold, float $weight = 0, bool $paginate = false): array
    {
        $query = EmbeddingService::normalize($query);
        if ($query === '' || ! is_finite($weight) || $weight < 0 || $weight > 1 || $limit < 1) {
            throw new InvalidArgumentException('Invalid query, weight or limit.');
        }
        $threshold = max(0, min(1, $threshold ?? config('semantica.similarity.threshold', 0.7)));
        if (config('semantica.similarity.metric', 'cosine') !== 'cosine') {
            throw new InvalidArgumentException('Only cosine similarity is supported.');
        }
        $types = $modelType === null ? DB::table('semantica_indexes')->whereNotNull('active')->pluck('type')->all() : [$modelType];
        $top = [];
        $total = 0;
        $vectors = [];
        foreach ($types as $type) {
            if ($type instanceof Builder) {
                $scope = clone $type;
            } else {
                $class = Relation::getMorphedModel($type) ?? $type;
                if (! is_subclass_of($class, Model::class) || ! (new \ReflectionClass($class))->isInstantiable()) {
                    throw new InvalidArgumentException('Invalid Eloquent model type.');
                }
                $scope = $class::query();
            }
            $model = $scope->getModel();
            $active = IndexManager::active($model->getMorphClass());
            if (! $active) {
                continue;
            }
            $profileKey = json_encode($active->profile, JSON_THROW_ON_ERROR);
            $vector = $weight === 1.0 ? [] : ($vectors[$profileKey] ??= $this->embeddingService->forProfile($active->profile)->generateEmbedding($query));
            $batches = $this->candidates($scope, $active, $vector, $limit, $weight, $paginate);
            foreach ($batches as $batch) {
                $models = (clone $scope)->whereKey($batch->pluck('embeddable_id')->all())->get()->keyBy(fn (Model $m): string => (string) $m->getKey());
                foreach ($batch as $row) {
                    $record = $models->get($row->embeddable_id);
                    if (! $record) {
                        continue;
                    }
                    $score = $vector === [] ? 0.0 : ($active->driver !== 'json' ? (float) $row->score : Embedding::cosineSimilarity($vector, $row->embedding));
                    if ($weight > 0) {
                        $score = (1 - $weight) * max(0, $score) + $weight * self::keywords($query, EmbeddingService::text($record));
                    }
                    $score = round(max(-1, min(1, $score)), 6);
                    if ($score < $threshold || ($weight > 0 && $score <= 0)) {
                        continue;
                    }
                    $total++;
                    $top[] = ['model' => $record, 'similarity' => $score];
                }
                usort($top, static fn ($a, $b) => $b['similarity'] <=> $a['similarity'] ?: strcmp($a['model']::class, $b['model']::class) ?: strcmp((string) $a['model']->getKey(), (string) $b['model']->getKey()));
                $top = array_slice($top, 0, $limit);
            }
        }

        return ['hits' => $top, 'total' => $total];
    }

    /** @param Builder<covariant Model> $scope
     * @param  array<float>  $vector
     * @return iterable<Enumerable<int,Embedding>>
     */
    private function candidates(Builder $scope, Generation $active, array $vector, int $limit, float $weight, bool $paginate): iterable
    {
        $model = $scope->getModel();
        $size = max(1, (int) config('semantica.batch_size', 100));
        $rows = Embedding::where('generation', $active->id);
        $native = $vector !== [] && $active->driver !== 'json';
        if ($native) {
            $param = [json_encode($vector, JSON_THROW_ON_ERROR)];
            $rows->select(['id', 'embeddable_id'])->selectRaw('1 - (embedding::vector <=> ?::vector) as score', $param);
        }
        // Hybrid scores and Scout pagination need the complete eligible set.
        if ($native && $weight === 0.0 && ! $paginate && $limit <= 100) {
            $keys = (clone $scope)->reorder()->select($model->getQualifiedKeyName().' as candidate');
            if ($model->getKeyType() === 'int') {
                // Preserve the primary-key index on the eligible table during nearest-neighbour scans.
                $rows->whereIn(DB::raw("case when embeddable_id ~ '^-?[0-9]{1,19}$' then embeddable_id::bigint end"), $keys);
            } else {
                $eligible = DB::query()->fromSub($keys, 'eligible')->selectRaw('candidate::text');
                $rows->whereIn('embeddable_id', $eligible);
            }
            if ($active->driver === 'hnsw') {
                $rows->orderByVectorDistance(new VectorColumn($active), $vector);
            } else {
                $rows->orderByRaw('round((1 - (embedding::vector <=> ?::vector))::numeric,6) desc, embeddable_id collate "C"', $param);
            }

            return [$rows->limit($limit)->get()];
        }

        return $rows->lazyById($size)->chunk($size);
    }

    private static function keywords(string $query, string $text): float
    {
        $split = static fn ($s) => array_unique(preg_split('/[^\pL\pN_-]+/u', mb_strtolower($s), flags: PREG_SPLIT_NO_EMPTY) ?: []);
        $terms = $split($query);

        return count(array_intersect($terms, $split($text))) / max(1, count($terms));
    }
}
