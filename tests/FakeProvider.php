<?php

namespace Dgtlss\Semantica\Tests;

use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;

class FakeProvider implements EmbeddingProviderInterface
{
    public int $calls = 0;

    public ?string $fail = null;

    public function __construct(public string $model = 'fixture') {}

    public function getDimensions(): int
    {
        return 2;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function generateEmbedding(string $text): array
    {
        $this->calls++;
        if ($text === $this->fail) {
            throw new \RuntimeException('Outage');
        }

        return str_starts_with($text, 'other') || $this->model === 'second' ? [0.0, 1.0] : [1.0, 0.0];
    }
}
