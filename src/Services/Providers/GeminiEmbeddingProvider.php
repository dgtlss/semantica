<?php

namespace Dgtlss\LaravelSemantica\Services\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiEmbeddingProvider implements EmbeddingProviderInterface
{
    /** @var array<string, mixed> $config */
    protected array $config;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        if (empty($config['api_key'])) {
            throw new \InvalidArgumentException('Gemini API key is required.');
        }
        $this->config = $config;
    }

    public function generateEmbedding(string $text): array
    {
        try {
            $response = Http::timeout(30)
                ->withHeaders([
                    'Content-Type' => 'application/json',
                ])
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$this->config['model']}:embedContent?key={$this->config['api_key']}", [
                    'content' => [
                        'parts' => [
                            ['text' => $text]
                        ]
                    ]
                ]);

            if ($response->failed()) {
                throw new \Exception('Gemini API request failed: ' . $response->body());
            }

            $data = $response->json();
            return $data['embedding']['values'];
        } catch (\Exception $e) {
            Log::error('Gemini embedding generation failed: ' . $e->getMessage());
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