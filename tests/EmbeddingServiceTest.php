<?php

use Dgtlss\Semantica\Models\Embedding;
use Dgtlss\Semantica\Services\EmbeddingService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('generates embeddings', function (): void {
    Http::fake([
        'api.openai.com/v1/embeddings' => Http::response([
            'data' => [
                ['embedding' => array_fill(0, 1536, 0.1)],
            ],
        ], 200),
    ]);

    $embeddingService = app(EmbeddingService::class);
    $text = 'This is a test text';

    $embedding = $embeddingService->generateEmbedding($text);

    expect($embedding)->toBeArray();
    expect(count($embedding))->toBe(1536); // for text-embedding-3-small
});

it('embeds a model', function (): void {
    Http::fake([
        'api.openai.com/v1/embeddings' => Http::response([
            'data' => [
                ['embedding' => array_fill(0, 1536, 0.1)],
            ],
        ], 200),
    ]);

    $model = new class extends Model
    {
        protected $table = 'test_models';

        protected $fillable = ['content'];

        public $timestamps = false;
    };

    $model = $model->create(['content' => 'Test content']);

    $embeddingService = app(EmbeddingService::class);
    $embeddingService->embed($model);

    $embedding = Embedding::where('embeddable_type', get_class($model))
        ->where('embeddable_id', $model->getKey())
        ->first();

    expect($embedding)->not->toBeNull();
    /** @var Embedding $embedding */
    expect($embedding->embedding)->toBeArray();
});
