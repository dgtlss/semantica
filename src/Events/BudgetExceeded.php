<?php

namespace Dgtlss\Semantica\Events;

final readonly class BudgetExceeded
{
    public function __construct(public string $period, public float $limit, public float $projected, public string $currency) {}
}
