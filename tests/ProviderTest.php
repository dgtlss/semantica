<?php

use Dgtlss\Semantica\Facades\Semantica;
use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\EmbeddingService;
use Dgtlss\Semantica\Tests\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('validates the provider response and records priced calls once', function (string $provider) {
    config(['semantica.provider' => $provider, "semantica.$provider.dimensions" => 2, 'semantica.usage' => true, 'semantica.pricing' => [$provider.':'.config("semantica.$provider.model") => ['per_million' => 2, 'currency' => 'GBP']]]);
    $response = match ($provider) {
        default => throw new InvalidArgumentException,
        'openai' => ['data' => [['embedding' => [1, 0]]], 'usage' => ['prompt_tokens' => 500]],
        'gemini' => ['embedding' => ['values' => [1, 0]]],
        'ollama' => ['embeddings' => [[1, 0]], 'prompt_eval_count' => 500],
    };
    Http::fakeSequence()->push('retry', 429)->push($response);
    $service = app(EmbeddingService::class);
    foreach ([1, 2] as $i) {
        expect($service->generateEmbedding('sample'))->toEqual([1, 0]);
    }
    Http::assertSentCount(2);
    expect(DB::table('semantica_usage')->count())->toBe(1);
    $row = DB::table('semantica_usage')->firstOrFail();
    if ($provider === 'gemini') {
        expect($row->tokens)->toBeNull()->and($row->cost)->toBeNull();
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key') && ! str_contains($r->url(), 'test-api-key'));
    } else {
        expect((float) $row->cost)->toBe(0.001)->and($row->currency)->toBe('GBP');
    }
    expect(Artisan::call('semantica:usage'))->toBe(0)->and(Artisan::output())->toContain($provider);
})->with(['openai', 'gemini', 'ollama']);
it('redacts permanent provider failures and does not retry', function () {
    Http::fakeSequence()->push('private input', 401);
    expect(fn () => app(EmbeddingService::class)->generateEmbedding('secret'))->toThrow(RuntimeException::class, 'Embedding request failed (openai, 401).');
    Http::assertSentCount(1);
});
it('rejects invalid vectors', function () {
    foreach ([[0, 0], [1], [1, INF], ['1', 0], [1, NAN]] as $input) {
        expect(fn () => Embedding::norm($input, 2))->toThrow(InvalidArgumentException::class);
    }
});
it('handles unicode and empty input explicitly', function () {
    $text = str_repeat('字', 8000);
    expect(EmbeddingService::normalize($text))->toBe($text);
    expect(fn () => EmbeddingService::normalize($text.'1'))->toThrow(InvalidArgumentException::class);
    expect(fn () => app(EmbeddingService::class)->generateEmbedding(' <br> '))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});
it('preserves the previous result if the provider returns a broken vector', function () {
    config(['semantica.openai.dimensions' => 2]);
    Http::fakeSequence()->push(['data' => [['embedding' => [1, 0]]]])->push(['data' => [['embedding' => [2]]]]);
    $post = Post::create(['content' => 'hello']);
    Semantica::embed($post);
    $post->update(['content' => 'new']);
    expect(fn () => Semantica::embed($post))->toThrow(InvalidArgumentException::class);
    expect(Embedding::firstOrFail()->embedding)->toBe([1, 0]);
});
it('queries the original model until the new profile is activated', function () {
    config(['semantica.openai.dimensions' => 2, 'semantica.cache.enabled' => false]);
    Http::fake(fn ($r) => Http::response(['data' => [['embedding' => $r['model'] === 'replacement' ? [0, 1] : [1, 0]]]]));
    $post = Post::create(['content' => 'before']);
    Semantica::embed($post);
    config(['semantica.openai.model' => 'replacement']);
    Semantica::clearResolvedInstances();
    expect(Semantica::searchModels('test'))->toHaveCount(1);
    expect(Artisan::call('semantica:reindex', ['model' => Post::class]))->toBe(0);
    expect(Semantica::searchModels('test'))->toHaveCount(1);
    expect(Http::recorded()->map(fn ($pair) => $pair[0]['model'])->all())->toBe(['text-embedding-3-small', 'text-embedding-3-small', 'replacement', 'replacement']);
});
it('inspects legacy rows offline and rebuilds from current sources without touching them', function () {
    $post = Post::create(['content' => 'source']);
    DB::table('embeddings')->insert(array_fill(0, 2, ['embeddable_id' => $post->getKey(), 'embeddable_type' => Post::class, 'embedding' => '[1,0]']));
    expect(Artisan::call('semantica:doctor', ['model' => Post::class]))->toBe(0)->and(Artisan::output())->toContain('1 duplicates', 'dimensions 2', 'Full rebuild candidates: 1');
    Http::assertNothingSent();
    config(['semantica.openai.dimensions' => 2]);
    Http::fakeSequence()->push(['data' => [['embedding' => [0, 1]]]]);
    expect(Artisan::call('semantica:index', ['model' => Post::class]))->toBe(0)->and(DB::table('embeddings')->count())->toBe(2)->and(Embedding::firstOrFail()->embedding)->toBe([0, 1]);
});
