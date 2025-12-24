<?php

namespace Dgtlss\LaravelSemantica\Services\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAIEmbeddingProvider implements EmbeddingProviderInterface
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
            $response = Http::timeout(30)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $this->config['api_key'],
                    'Content-Type' => 'application/json',
                ])
                ->post('https://api.openai.com/v1/embeddings', [
                    'input' => $text,
                    'model' => $this->config['model'],
                ]);

            if ($response->failed()) {
                throw new \Exception('OpenAI API request failed: ' . $response->body());
            }

            $data = $response->json();
            return $data['data'][0]['embedding'];
        } catch (\Exception $e) {
            Log::error('OpenAI embedding generation failed: ' . $e->getMessage());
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