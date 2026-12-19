<?php

namespace Dgtlss\Semantica\Testing;

use Dgtlss\Semantica\Events\EmbeddingFailed;
use Dgtlss\Semantica\Events\ModelEmbedded;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Assert;

final class FakeEmbeddings implements EmbeddingProviderInterface
{
    /** @var list<ModelEmbedded> */
    public array $embedded = [];

    /** @var list<EmbeddingFailed> */
    public array $failures = [];

    /** @var list<string> */
    public array $requests = [];

    /** @param array<string,list<float>| \Throwable> $answers */
    public function __construct(private array $answers) {}

    public function getModel(): string
    {
        return 'semantica-fake';
    }

    public function getDimensions(): int
    {
        foreach ($this->answers as $value) {
            if (is_array($value)) {
                return count($value);
            }
        }

        return 16;
    }

    public function generateEmbedding(string $text): array
    {
        $this->requests[] = $text;
        $answer = $this->answers[$text] ?? null;
        if ($answer instanceof \Throwable) {
            throw $answer;
        }
        if ($answer !== null) {
            return $answer;
        }
        $bytes = hash('sha256', $text, true);
        $vector = [];
        for ($i = 0; $i < $this->getDimensions(); $i++) {
            $vector[] = (ord($bytes[$i % 32]) + 1) / 256;
        }

        return $vector;
    }

    public function assertEmbedded(Model $model, ?int $passages = null): void
    {
        $found = false;
        foreach ($this->embedded as $item) {
            if ($item->type === $model->getMorphClass() && $item->key === (string) $model->getKey() && ($passages === null || $passages === $item->passages)) {
                $found = true;
                break;
            }
        }
        Assert::assertTrue($found, 'Model was not embedded with the expected passage count.');
    }

    public function assertNothingFailed(): void
    {
        Assert::assertCount(0, $this->failures);
    }
}
