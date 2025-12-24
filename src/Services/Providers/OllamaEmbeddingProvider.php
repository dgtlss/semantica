<?php

namespace Dgtlss\LaravelSemantica\Services\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OllamaEmbeddingProvider implements EmbeddingProviderInterface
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
        try {
            $response = Http::timeout(60) // Local models might take longer
                ->withHeaders([
                    'Content-Type' => 'application/json',
                ])
                ->post($this->config['base_url'] . '/api/embeddings', [
                    'model' => $this->config['model'],
                    'prompt' => $text,
                ]);

            if ($response->failed()) {
                throw new \Exception('Ollama API request failed: ' . $response->body());
            }

            $data = $response->json();
            return $data['embedding'];
        } catch (\Exception $e) {
            Log::error('Ollama embedding generation failed: ' . $e->getMessage());
            throw $e;
        }
    }

    public function getModel(): string
    {
        return $this->config['model'];
    }

    public function getDimensions(): int
    {
        return $this->config['dimensions'];
    }
}