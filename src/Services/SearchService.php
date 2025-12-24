<?php

namespace Dgtlss\LaravelSemantica\Services;

use Dgtlss\LaravelSemantica\Models\Embedding;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class SearchService
{
    protected \Dgtlss\LaravelSemantica\Services\EmbeddingService $embeddingService;
    /** @var array<string, mixed> $config */
    protected array $config;

    /** @param array<string, mixed> $config */
    public function __construct(EmbeddingService $embeddingService, array $config)
    {
        $this->embeddingService = $embeddingService;
        $this->config = $config;
    }

    /**
     * Perform semantic search.
     * @return array<array<string, mixed>>
     */
    public function search(string $query, ?string $modelType = null, int $limit = 10, ?float $threshold = null): array
    {
        // Validate and sanitize inputs
        $query = trim($query);
        if ($query === '' || $query === '0') {
            throw new \InvalidArgumentException('Search query cannot be empty.');
        }

        if ($modelType && !$this->isValidModelClass($modelType)) {
            throw new \InvalidArgumentException('Invalid model type specified.');
        }

        $limit = max(1, min($limit, 100)); // Limit between 1 and 100
        $threshold = $threshold ?? $this->config['similarity']['threshold'];
        $threshold = max(0.0, min($threshold, 1.0)); // Ensure threshold is between 0 and 1

        $queryEmbedding = $this->embeddingService->generateEmbedding($query);

        $similarEmbeddings = Embedding::findSimilar(
            $queryEmbedding,
            $modelType,
            $threshold,
            $limit
        );

        $results = [];
        foreach ($similarEmbeddings as $similarEmbedding) {
            if (!$this->isValidModelClass($similarEmbedding['embeddable_type'])) {
                continue; // Skip invalid model types
            }

            try {
                $model = $similarEmbedding['embeddable_type']::find($similarEmbedding['embeddable_id']);
                if ($model) {
                    $results[] = [
                        'model' => $model,
                        'similarity' => $similarEmbedding['similarity'],
                    ];
                }
            } catch (\Exception $e) {
                Log::warning('Failed to load model during search', [
                    'type' => $similarEmbedding['embeddable_type'],
                    'id' => $similarEmbedding['embeddable_id'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }

    /**
     * Search and return models directly.
     */
    // @phpstan-ignore missingType.generics
    public function searchModels(string $query, ?string $modelType = null, int $limit = 10, ?float $threshold = null): Collection
    {
        /** @var array<array{model: Model, similarity: float}> $results */
        $results = $this->search($query, $modelType, $limit, $threshold);

        return Collection::make(collect($results)->pluck('model')->all());
    }

    /**
     * Check if a class is a valid Eloquent model.
     */
    protected function isValidModelClass(string $class): bool
    {
        if (!class_exists($class)) {
            return false;
        }

        $reflectionClass = new \ReflectionClass($class);
        return $reflectionClass->isSubclassOf(Model::class) && !$reflectionClass->isAbstract();
    }

    /**
     * Get embedding for a model.
     */
    public function embed(Model $model): void
    {
        $this->embeddingService->embed($model);
    }
}