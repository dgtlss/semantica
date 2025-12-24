<?php

namespace Dgtlss\LaravelSemantica\Services\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AnthropicEmbeddingProvider implements EmbeddingProviderInterface
{
    /** @var array<string, mixed> $config */
    protected array $config;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function generateEmbedding(string $text): array
    {
        // Note: Anthropic doesn't currently provide a dedicated embedding API
        // This is a placeholder for future implementation or alternative approaches
        throw new \Exception('Anthropic does not provide embedding APIs. Consider using OpenAI, Gemini, or Ollama for embeddings.');
    }

    public function getModel(): string
    {
        return $this->config['model'];
    }

    public function getDimensions(): int
    {
        // Placeholder - would need to be determined based on model
        return $this->config['dimensions'] ?? 1536;
    }
}