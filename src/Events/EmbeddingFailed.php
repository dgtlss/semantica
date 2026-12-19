<?php

namespace Dgtlss\Semantica\Events;

final readonly class EmbeddingFailed
{
    public function __construct(public string $provider, public string $model, public string $reason) {}
}
