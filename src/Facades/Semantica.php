<?php

namespace Dgtlss\Semantica\Facades;

use Illuminate\Support\Facades\Facade;
use Dgtlss\Semantica\Services\SearchService;

/**
 * @method static array<array<string, mixed>> search(string $query, string $model = null, int $limit = 10, float $threshold = null)
 * @method static void embed(mixed $model)
 */
class Semantica extends Facade
{
    protected static function getFacadeAccessor()
    {
        return SearchService::class;
    }
}