<?php

namespace Dgtlss\Semantica\Services;

use Dgtlss\Semantica\Events\EmbeddingFailed;
use Dgtlss\Semantica\Events\EmbeddingGenerated;
use Dgtlss\Semantica\Events\ProviderFailedOver;
use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\Semantica\Services\Providers\GeminiEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\HttpProvider;
use Dgtlss\Semantica\Services\Providers\OllamaEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\OpenAIEmbeddingProvider;
use Dgtlss\Semantica\Services\Providers\ProviderUnavailable;
use Dgtlss\Semantica\Testing\FakeEmbeddings;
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

        $settings = ['name' => $name] + ($config[$name] ?? []);
        if ($name !== 'openai' && ($settings['driver'] ?? null) === 'openai' && empty($settings['base_url'])) {
            throw new InvalidArgumentException('Configure a base_url for the OpenAI-compatible replica.');
        }

        return match ($settings['driver'] ?? $name) {
            'openai' => new OpenAIEmbeddingProvider($settings),
            'gemini' => new GeminiEmbeddingProvider($settings),
            'ollama' => new OllamaEmbeddingProvider($settings),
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
        if ($this->provider instanceof FakeEmbeddings && $profile != $this->profile()) {
            throw new RuntimeException('Use a fresh test index with Semantica::fake().');
        }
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
        $this->usage = null;
        $text = self::normalize($text);
        if ($text === '') {
            throw new InvalidArgumentException('Embedding text is empty.');
        }
        $cache = $this->config['cache'];
        $key = $cache['prefix'].hash('sha256', json_encode($this->profile(), JSON_THROW_ON_ERROR).$text);
        $vector = $cache['enabled'] ? Cache::get($key) : null;
        $new = $vector === null;
        $name = $this->config['provider'];
        try {
            $vector ??= $this->request($text, $name);
            if (! $new) {
                Embedding::norm($vector, $this->provider->getDimensions());
            }
        } catch (\Throwable $e) {
            event(new EmbeddingFailed($name, $this->provider->getModel(), $e::class));
            throw $e;
        }
        if ($new && $cache['enabled']) {
            Cache::put($key, $vector, $cache['ttl']);
        }

        return $vector;
    }

    /** @return array<float> */
    private function request(string $text, string $primary): array
    {
        try {
            $vector = $this->provider->generateEmbedding($text);
            Embedding::norm($vector, $this->provider->getDimensions());
            $this->track($primary, $this->provider);

            return $vector;
        } catch (ProviderUnavailable $error) {
            $space = $this->config[$primary]['space'] ?? null;
            if (! $space || $this->provider->getModel() !== config("semantica.$primary.model")) {
                throw $error;
            }
            foreach ($this->config['failover'][$primary] ?? [] as $name) {
                if ($primary === $name || ($this->config[$name]['space'] ?? null) !== $space) {
                    continue;
                }
                $fallback = self::provider(['provider' => $name] + $this->config);
                if ($fallback->getDimensions() !== $this->provider->getDimensions()) {
                    continue;
                }
                try {
                    $vector = $fallback->generateEmbedding($text);
                } catch (ProviderUnavailable) {
                    continue;
                }
                Embedding::norm($vector, $fallback->getDimensions());
                $this->track($name, $fallback);
                event(new ProviderFailedOver($primary, $name));

                return $vector;
            }
            throw $error;
        }
    }

    public ?string $usage = null;

    private function track(string $provider, EmbeddingProviderInterface $client): void
    {
        $tokens = $client instanceof HttpProvider ? $client->tokens() : null;
        event(new EmbeddingGenerated($provider, $client->getModel(), $client->getDimensions()));
        $this->usage = $provider.' / '.$client->getModel().' · '.($tokens === null ? 'tokens unknown' : $tokens.' tokens');
    }

    public static function text(Model $model): string
    {
        $fields = config('semantica.fields', [])[$model::class] ?? ['content'];
        $raw = method_exists($model, 'getEmbeddingText') ? $model->getEmbeddingText() : implode(' ', array_map(fn ($field) => $model->getAttribute($field), $fields));
        if (! mb_check_encoding($raw, 'UTF-8')) {
            throw new InvalidArgumentException('Expected UTF-8.');
        }
        $raw = strip_tags((string) preg_replace('~</?(?:p|div|br|li|h[1-6])\b[^>]*>~i', "\n", $raw));

        return trim((string) preg_replace(['/[\h]+/u', '/\s*\R\s*/u'], [' ', "\n"], $raw));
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
