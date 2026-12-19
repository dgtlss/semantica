<?php

namespace Dgtlss\Semantica\Events;

final readonly class SearchPerformed
{
    public function __construct(public int $results, public float $milliseconds, public bool $hybrid) {}
}
