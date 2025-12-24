<?php

namespace Dgtlss\LaravelSemantica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property array<float> $embedding
 * @property array<string, mixed> $metadata
 * @property string $embeddable_type
 * @property int $embeddable_id
 */
class Embedding extends Model
{
    protected $fillable = [
        'embeddable_type',
        'embeddable_id',
        'embedding',
        'metadata',
    ];

    protected $casts = [
        'embedding' => 'array',
        'metadata' => 'array',
    ];

    protected $hidden = [
        'embedding', // Hide embeddings from JSON responses for security
    ];

    // @phpstan-ignore missingType.generics
    public function embeddable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Find similar embeddings using cosine similarity.
     *
     * @param array<float> $queryEmbedding
     * @return array<array<string, mixed>>
     */
    public static function findSimilar(array $queryEmbedding, ?string $type = null, ?float $threshold = null, int $limit = 10): array
    {
        $threshold = $threshold ?? 0.7;

        // Validate inputs
        if ($queryEmbedding === []) {
            return [];
        }

        $embeddings = self::query()
            ->when($type, fn($q) => $q->where('embeddable_type', $type))
            ->get();

        // Limit the number of embeddings to process for performance and security
        if ($embeddings->count() > 10000) {
            // If too many, consider adding database indexes or vector database
            // For now, limit to prevent memory exhaustion attacks
            $embeddings = $embeddings->take(10000);
        }

        /** @var array<array<string, mixed>> $similarities */
        $similarities = [];
        foreach ($embeddings as $embedding) {
            $embeddingData = $embedding->getAttribute('embedding');
            if (!is_array($embeddingData) || $embeddingData === []) {
                continue; // Skip invalid embeddings
            }

            $similarity = self::cosineSimilarity($queryEmbedding, $embeddingData);
            if ($similarity >= $threshold) {
                $attributes = $embedding->getAttributes();
                $similarities[] = [
                    'embedding_id' => $embedding->id,
                    'embeddable_type' => $attributes['embeddable_type'] ?? '',
                    'embeddable_id' => $attributes['embeddable_id'] ?? 0,
                    'similarity' => $similarity,
                ];
            }
        }

        // Sort by similarity descending
        usort($similarities, fn(array $a, array $b): int => $b['similarity'] <=> $a['similarity']);

        return array_slice($similarities, 0, $limit);
    }

    /**
     * Calculate cosine similarity between two vectors.
     *
     * @param array<float> $a
     * @param array<float> $b
     */
    public static function cosineSimilarity(array $a, array $b): float
    {
        $dotProduct = 0;
        $normA = 0;
        $normB = 0;

        foreach ($a as $i => $valA) {
            $valB = $b[$i] ?? 0;
            $dotProduct += $valA * $valB;
            $normA += $valA * $valA;
            $normB += $valB * $valB;
        }

        $normA = sqrt($normA);
        $normB = sqrt($normB);

        if ($normA == 0 || $normB == 0) {
            return 0;
        }

        return $dotProduct / ($normA * $normB);
    }
}