<?php

namespace Dgtlss\Semantica\Events;

final readonly class ReindexCompleted
{
    public function __construct(public string $type, public int $records) {}
}
