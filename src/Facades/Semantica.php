<?php

namespace Dgtlss\Semantica\Facades;

use Dgtlss\Semantica\Services\SearchService;
use Illuminate\Support\Facades\Facade;

/** @mixin SearchService */
class Semantica extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SearchService::class;
    }
}
