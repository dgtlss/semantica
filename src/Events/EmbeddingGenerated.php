<?php

namespace Dgtlss\Semantica\Events;

final readonly class EmbeddingGenerated
{
    public function __construct(public string $provider, public string $model, public int $dimensions) {}
}
