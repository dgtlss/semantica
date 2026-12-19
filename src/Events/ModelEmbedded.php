<?php

namespace Dgtlss\Semantica\Events;

final readonly class ModelEmbedded
{
    public function __construct(public string $type, public string $key, public int $passages) {}
}
