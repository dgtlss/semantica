<?php

namespace Dgtlss\Semantica\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class Generation
{
    /** @param array<string,mixed> $profile */
    public function __construct(public string $id, public string $driver, public array $profile)
    {
        if (! Str::isUuid($id)) {
            throw new RuntimeException('Invalid generation ID.');
        }
    }

    public static function create(EmbeddingService $service): self
    {
        $g = new self((string) Str::uuid(), config('semantica.driver', 'json'), $service->profile());
        $g->check();

        return $g;
    }

    public function check(): void
    {
        if ($this->driver === 'json') {
            return;
        }
        if (! in_array($this->driver, ['pgvector', 'hnsw'], true) || DB::connection()->getDriverName() !== 'pgsql' || ! DB::table('pg_extension')->where('extname', 'vector')->exists()) {
            throw new RuntimeException('Select json or install pgvector on PostgreSQL.');
        }
        if ($this->profile['dimensions'] > ($this->driver === 'hnsw' ? 2000 : 16000)) {
            throw new RuntimeException('Unsupported pgvector dimensions.');
        }
    }

    public function encode(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR);
    }

    public static function from(?string $value): ?self
    {
        return $value ? new self(...json_decode($value, true, flags: JSON_THROW_ON_ERROR)) : null;
    }

    public function expression(): string
    {
        $size = (int) $this->profile['dimensions'];

        return "(embedding::vector($size))";
    }

    public function indexName(): string
    {
        return 'semantica_hnsw_'.str_replace('-', '', $this->id);
    }

    public function verify(): void
    {
        $this->check();
        if ($this->driver === 'hnsw' && ! DB::table('pg_indexes')->where('indexname', $this->indexName())->exists()) {
            throw new RuntimeException('HNSW index missing. Resume after correcting PostgreSQL settings.');
        }
        $rows = DB::table('semantica_embeddings')->where('generation', $this->id);
        if ($this->driver !== 'json') {
            // Cast every staged value before exposing the generation to queries.
            $rows->selectRaw('min(vector_dims(embedding::vector)) as smallest,max(vector_dims(embedding::vector)) as largest');
            $range = $rows->firstOrFail();
            if ($range->smallest !== null && ($range->smallest !== $this->profile['dimensions'] || $range->largest !== $this->profile['dimensions'])) {
                throw new RuntimeException('Incompatible vector dimensions in replacement index.');
            }
        }
    }

    public function prepare(): void
    {
        if ($this->driver !== 'hnsw') {
            return;
        }
        $table = DB::connection()->getQueryGrammar()->wrapTable('semantica_embeddings');
        $id = DB::connection()->getPdo()->quote($this->id);
        DB::statement("CREATE INDEX IF NOT EXISTS {$this->indexName()} ON $table USING hnsw ({$this->expression()} vector_cosine_ops) WHERE generation = $id");
    }
}
