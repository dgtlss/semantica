<?php

namespace Dgtlss\Semantica\Services\Providers;

use Dgtlss\Semantica\Services\Budget;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class HttpProvider implements EmbeddingProviderInterface
{
    /** @param array<string,mixed> $config */
    public function __construct(protected array $config) {}

    private ?int $tokens = null;

    public function tokens(): ?int
    {
        return $this->tokens;
    }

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
    protected function request(string $text, string $provider, string $url, array $headers, array $body, string $path, string $usage): array
    {
        $provider = $this->config['name'] ?? $provider;
        $id = Budget::reserve($provider, $this->getModel(), $text);
        $billed = false;
        try {
            for ($attempt = 0; $attempt < 3; $attempt++) {
                try {
                    $response = Http::withoutRedirecting()->timeout(30)->withHeaders($headers)->post($url, $body);
                    if ($response->successful()) {
                        $tokens = $response->json($usage);
                        $billed = true;
                        $this->tokens = is_int($tokens) ? $tokens : null;
                        Budget::finish($id, $provider, $this->getModel(), is_int($tokens) ? $tokens : null);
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
            $message = "Embedding request failed ($provider, $status).";
            if ($status === 'connection failure' || $status >= 500 || in_array($status, [408, 429], true)) {
                throw new ProviderUnavailable($message);
            }
            throw new RuntimeException($message);
        } finally {
            if (! $billed && $id !== null) {
                DB::table('semantica_usage')->where('id', $id)->delete();
            }
        }
    }
}
