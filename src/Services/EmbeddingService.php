<?php

namespace Dgtlss\Semantica\Services;

use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\Semantica\Services\Providers\GeminiEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\OllamaEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\OpenAIEmbeddingProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;

class EmbeddingService
{
    /** @param array<string,mixed> $config */
    public function __construct(private EmbeddingProviderInterface $provider, private array $config) {}

    /** @param array<string,mixed> $config */
    public static function provider(array $config): EmbeddingProviderInterface
    {
        $name = $config['provider'];

        return match ($name) {
            'openai' => new OpenAIEmbeddingProvider($config[$name]),
            'gemini' => new GeminiEmbeddingProvider($config[$name]),
            'ollama' => new OllamaEmbeddingProvider($config[$name]),
            default => throw new InvalidArgumentException('Unsupported provider. Choose openai, gemini, ollama or bind EmbeddingProviderInterface.'),
        };
    }

    /** @return array<string,mixed> */
    public function profile(): array
    {
        $dimensions = $this->provider->getDimensions();
        if ($dimensions < 1) {
            throw new InvalidArgumentException('Dimensions must be positive.');
        }

        return ['provider' => $this->config['provider'], 'model' => $this->provider->getModel(), 'dimensions' => $dimensions, 'version' => 2];
    }

    /** @param array<string,mixed> $profile */
    public function forProfile(array $profile): self
    {
        if ($profile == $this->profile()) {
            return $this;
        }
        $config = $this->config;
        $name = $profile['provider'];
        if (! isset($config[$name]) || $profile['version'] !== 2) {
            throw new RuntimeException('Active profile unavailable. Restore settings or reindex.');
        }
        $config['provider'] = $name;
        $config[$name]['model'] = $profile['model'];
        $config[$name]['dimensions'] = $profile['dimensions'];

        return new self(self::provider($config), $config);
    }

    public static function normalize(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('Expected UTF-8.');
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
        if (mb_strlen($text) > 8000) {
            throw new InvalidArgumentException('Embedding input exceeds 8000 characters.');
        }

        return $text;
    }

    /** @return array<float> */
    public function generateEmbedding(string $text): array
    {
        $text = self::normalize($text);
        if ($text === '') {
            throw new InvalidArgumentException('Embedding text is empty.');
        }
        $cache = $this->config['cache'];
        $key = $cache['prefix'].hash('sha256', json_encode($this->profile(), JSON_THROW_ON_ERROR).$text);
        $vector = $cache['enabled'] ? Cache::get($key) : null;
        $new = $vector === null;
        $vector ??= $this->provider->generateEmbedding($text);
        Embedding::norm($vector, $this->provider->getDimensions());
        if ($new && $cache['enabled']) {
            Cache::put($key, $vector, $cache['ttl']);
        }

        return $vector;
    }

    public static function text(Model $model): string
    {
        if (method_exists($model, 'getEmbeddingText')) {
            return self::normalize($model->getEmbeddingText());
        }
        $fields = config('semantica.fields', [])[$model::class] ?? ['content'];

        return self::normalize(implode(' ', array_map(fn ($field) => $model->getAttribute($field), $fields)));
    }

    public function embed(Model $model): void
    {
        (new IndexManager($this))->sync($model);
    }

    /** @param iterable<Model> $models */
    public function batchEmbed(iterable $models): void
    {
        foreach ($models as $model) {
            $this->embed($model);
        }
    }
}
