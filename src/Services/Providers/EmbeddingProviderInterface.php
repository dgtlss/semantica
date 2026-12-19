<?php

namespace Dgtlss\Semantica\Services\Providers;

interface EmbeddingProviderInterface
{
    /**
     * Generate embedding for the given text.
     *
     * @return array<float>
     */
    public function generateEmbedding(string $text): array;

    /**
     * Get the model name being used.
     */
    public function getModel(): string;

    /**
     * Get the dimensions of the embeddings.
     */
    public function getDimensions(): int;
}
