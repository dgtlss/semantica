<?php

namespace Dgtlss\Semantica\Facades;

use Dgtlss\Semantica\Events\EmbeddingFailed;
use Dgtlss\Semantica\Events\ModelEmbedded;
use Dgtlss\Semantica\Services\Providers\EmbeddingProviderInterface;
use Dgtlss\Semantica\Services\SearchService;
use Dgtlss\Semantica\Testing\FakeEmbeddings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;

/** @mixin SearchService */
class Semantica extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return SearchService::class;
    }

    /** @param array<string,list<float>|\Throwable> $answers */
    public static function fake(array $answers = []): FakeEmbeddings
    {
        $fake = new FakeEmbeddings($answers);
        app()->instance(FakeEmbeddings::class, $fake);
        app()->instance(EmbeddingProviderInterface::class, $fake);
        config(['semantica.auto_embed' => true, 'semantica.queue' => null, 'semantica.cache.enabled' => false, 'semantica.provider' => 'fake']);
        static::clearResolvedInstance(SearchService::class);
        Event::listen(ModelEmbedded::class, static function (ModelEmbedded $e) use ($fake) {
            $fake->embedded[] = $e;
        });
        Event::listen(EmbeddingFailed::class, static function (EmbeddingFailed $e) use ($fake) {
            $fake->failures[] = $e;
        });

        return $fake;
    }

    public static function assertEmbedded(Model $model, ?int $passages = null): void
    {
        app(FakeEmbeddings::class)->assertEmbedded($model, $passages);
    }

    public static function assertNothingFailed(): void
    {
        app(FakeEmbeddings::class)->assertNothingFailed();
    }
}
