<?php

use Dgtlss\LaravelSemantica\Services\SearchService;
use Dgtlss\LaravelSemantica\Models\Embedding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('performs semantic search', function (): void {
    Http::fake([
        'api.openai.com/v1/embeddings' => Http::response([
            'data' => [
                ['embedding' => array_fill(0, 1536, 0.1)]
            ]
        ], 200)
    ]);

    // Create a test model
    $model = new /** @property int $id */ class extends \Illuminate\Database\Eloquent\Model {
        protected $table = 'test_models';
        protected $fillable = ['content'];
        public $timestamps = false;
    };
    $model = $model->create(['content' => 'Laravel is a PHP framework']);

    Embedding::create([
        'embeddable_type' => get_class($model),
        'embeddable_id' => $model->id,
        'embedding' => array_fill(0, 1536, 0.1), // mock embedding
        'metadata' => ['model' => 'text-embedding-3-small'],
    ]);

    $searchService = app(SearchService::class);
    $results = $searchService->search('PHP framework', get_class($model));

    expect($results)->toBeArray();
    expect(count($results))->toBe(1);
});