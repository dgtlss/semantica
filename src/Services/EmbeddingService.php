<?php

namespace Dgtlss\LaravelSemantica\Services;

use Dgtlss\LaravelSemantica\Models\Embedding;
use Dgtlss\LaravelSemantica\Services\Providers\EmbeddingProviderInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class EmbeddingService
{
    /** @var array<string, mixed> $config */
    protected array $config;
    protected EmbeddingProviderInterface $provider;

    /** @param array<string, mixed> $config */
    public function __construct(EmbeddingProviderInterface $embeddingProvider, array $config)
    {
        $this->provider = $embeddingProvider;
        $this->config = $config;
    }

    /**
     * Generate embedding for text.
     * @return array<float>
     */
    public function generateEmbedding(string $text): array
    {
        // Sanitize input text to prevent injection or malicious content
        $text = $this->sanitizeText($text);

        if (in_array(trim($text), ['', '0'], true)) {
            throw new \InvalidArgumentException('Text cannot be empty for embedding generation.');
        }

        $cacheKey = $this->config['cache']['prefix'] . 'embedding:' . hash('sha256', $text);
        if ($this->config['cache']['enabled'] && Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $embedding = $this->provider->generateEmbedding($text);

            if ($this->config['cache']['enabled']) {
                Cache::put($cacheKey, $embedding, $this->config['cache']['ttl']);
            }

            return $embedding;
        } catch (\Exception $e) {
            Log::error('Embedding generation failed: ' . $e->getMessage(), [
                'text_length' => strlen($text),
                'provider' => $this->config['provider'],
                'model' => $this->provider->getModel(),
            ]);
            throw $e;
        }
    }

    /**
     * Embed a model instance.
     */
    public function embed(Model $model): void
    {
        $text = $this->getModelText($model);
        if ($text === '' || $text === '0') {
            return;
        }

        $embedding = $this->generateEmbedding($text);

        Embedding::updateOrCreate(
            [
                'embeddable_type' => get_class($model),
                'embeddable_id' => $model->getKey(),
            ],
            [
                'embedding' => $embedding,
                'metadata' => [
                    'provider' => $this->config['provider'],
                    'model' => $this->provider->getModel(),
                    'timestamp' => now()->toISOString(),
                ],
            ]
        );
    }

    /**
     * Sanitize text for embedding generation.
     */
    protected function sanitizeText(string $text): string
    {
        // Remove potentially harmful content while preserving semantic meaning
        $text = strip_tags($text); // Remove HTML tags
        $text = (string) preg_replace('/\s+/', ' ', $text); // Normalize whitespace
        $text = trim($text);

        // Limit text length to prevent abuse (OpenAI has limits, but add safety)
        return substr($text, 0, 8000);
    }

    /**
     * Get text content from model.
     */
    protected function getModelText(Model $model): string
    {
        if (method_exists($model, 'getEmbeddingText')) {
            $text = $model->getEmbeddingText();
            return (string) $text;
        }

        $fields = config('semantica.fields.' . get_class($model), ['content']);
        $text = '';

        foreach ($fields as $field) {
            if (isset($model->$field) && is_string($model->$field)) {
                $text .= $model->$field . ' ';
            }
        }

        return trim($text);
    }

    /**
     * Batch embed multiple models.
     * @param iterable<Model> $models
     */
    public function batchEmbed(iterable $models): void
    {
        foreach ($models as $model) {
            $this->embed($model);
        }
    }
}