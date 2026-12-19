<?php

namespace Dgtlss\Semantica\Services;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/** Match the typed expression used in the partial HNSW index. */
final readonly class VectorColumn implements Expression
{
    public function __construct(private Generation $generation) {}

    public function getValue(Grammar $grammar): string
    {
        return $this->generation->expression();
    }
}
