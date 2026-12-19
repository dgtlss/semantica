<?php

namespace Dgtlss\Semantica\Events;

final readonly class ProviderFailedOver
{
    public function __construct(public string $primary, public string $fallback) {}
}
