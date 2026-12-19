<?php

namespace Dgtlss\Semantica\Services\Providers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class HttpProvider implements EmbeddingProviderInterface
{
    /** @param array<string,mixed> $config */
    public function __construct(protected array $config) {}

    public function getModel(): string
    {
        return $this->config['model'];
    }

    public function getDimensions(): int
    {
        return $this->config['dimensions'];
    }

    protected function apiKey(): string
    {
        if (empty($this->config['api_key'])) {
            throw new RuntimeException('Missing embedding API key.');
        }

        return $this->config['api_key'];
    }

    /** @param array<string,string> $headers
     * @param array<string,mixed> $body
     * @return array<float> */
    protected function request(string $provider, string $url, array $headers, array $body, string $path, string $usage): array
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                $response = Http::withoutRedirecting()->timeout(30)->withHeaders($headers)->post($url, $body);
                if ($response->successful()) {
                    $tokens = $response->json($usage);
                    if (config('semantica.usage')) {
                        $this->record($provider, is_int($tokens) ? $tokens : null);
                    }
                    $vector = $response->json($path);
                    if (! is_array($vector)) {
                        throw new RuntimeException("Invalid $provider response.");
                    }

                    return $vector;
                }
                $status = $response->status();
                if (! $response->serverError() && ! in_array($status, [408, 429], true)) {
                    break;
                }
            } catch (ConnectionException) {
                $status = 'connection failure';
            }
            if ($attempt < 2) {
                usleep(100000 * ($attempt + 1));
            }
        }
        throw new RuntimeException("Embedding request failed ($provider, $status).");
    }

    private function record(string $provider, ?int $tokens): void
    {
        $model = $this->getModel();
        $price = config('semantica.pricing', [])[$provider.':'.$model] ?? null;
        $priced = $tokens !== null && isset($price['per_million'],$price['currency']) && is_numeric($price['per_million']) && $price['per_million'] >= 0 && preg_match('/^[A-Z]{3}$/', $price['currency']);
        DB::table('semantica_usage')->insert([
            'provider' => $provider, 'model' => $model, 'tokens' => $tokens, 'cost' => $priced ? $tokens * $price['per_million'] / 1000000 : null, 'currency' => $priced ? $price['currency'] : null, 'created_at' => now(),
        ]);
    }
}
