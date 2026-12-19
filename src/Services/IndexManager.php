<?php

namespace Dgtlss\Semantica\Services;

use Dgtlss\Semantica\Models\Embedding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class IndexManager
{
    public function __construct(private EmbeddingService $service) {}

    public static function state(string $type): Builder
    {
        return DB::table('semantica_indexes')->where('type', $type);
    }

    public static function active(string $type): ?Generation
    {
        return Generation::from(self::state($type)->value('active'));
    }

    private function locked(string $type, callable $work): mixed
    {
        return Cache::lock('semantica:write:'.$type, 180)->block(15, $work);
    }

    public function sync(Model $model, bool $remove = false, bool $reload = false, bool $dry = false): string
    {
        $type = $model->getMorphClass();
        $key = $model->getKey() ?? throw new RuntimeException('Save model before indexing.');

        return $this->locked($type, function () use ($model, $type, $key, $remove, $reload, $dry) {
            $state = self::state($type)->first();
            $active = Generation::from($state->active ?? null);
            if ($reload) {
                $model = $model->newQuery()->whereKey($key)->first();
            }
            if (! $model || $remove) {
                if (! $active && ! isset($state->building)) {
                    return 'unchanged';
                }
                $model = null;
            }
            if (! $active && $model) {
                $active = Generation::create($this->service);
                if (! $dry) {
                    $active->prepare();
                    self::state($type)->updateOrInsert(['type' => $type], ['active' => $active->encode()]);
                }
            }
            if (! $dry && ($building = Generation::from($state->building ?? null))) {
                DB::table('semantica_changes')->upsert([['generation' => $building->id, 'key' => $key, 'revision' => (string) Str::uuid()]], ['generation', 'key'], ['revision']);
            }

            return $active ? $this->write($active, $type, (string) $key, $model, $dry) : 'unchanged';
        });
    }

    private function write(Generation $g, string $type, string $key, ?Model $model, bool $dry = false): string
    {
        $identity = ['generation' => $g->id, 'embeddable_type' => $type, 'embeddable_id' => $key];
        $row = Embedding::where($identity)->first();
        $text = $model ? EmbeddingService::text($model) : '';
        if ($text === '') {
            if (! $row) {
                return 'unchanged';
            }
            if (! $dry) {
                $row->delete();
            }

            return 'removed';
        }
        $fingerprint = hash('sha256', $text);
        if ($row?->fingerprint === $fingerprint) {
            return 'unchanged';
        }
        if (! $dry) {
            $vector = $this->service->forProfile($g->profile)->generateEmbedding($text);
            Embedding::upsert([$identity + ['fingerprint' => $fingerprint, 'embedding' => json_encode($vector, JSON_THROW_ON_ERROR)]], array_keys($identity), ['fingerprint', 'embedding']);
        }

        return $row ? 'updated' : 'inserted';
    }

    /** @return array<string,int> */
    public function index(Model $model, int $chunk, bool $dry): array
    {
        $counts = array_fill_keys(['inserted', 'updated', 'unchanged', 'removed', 'failed'], 0);
        foreach ($model->newQuery()->lazyById($chunk) as $item) {
            try {
                $counts[$this->sync($item, reload: true, dry: $dry)]++;
            } catch (Throwable $e) {
                $counts['failed']++;
                report($e);
            }
        }
        $active = self::active($model->getMorphClass());
        if ($active) {
            foreach (Embedding::where('generation', $active->id)->select(['id', 'embeddable_id'])->lazyById($chunk)->chunk($chunk) as $rows) {
                $keys = $rows->pluck('embeddable_id')->all();
                $known = $model->newQuery()->whereKey($keys)->pluck($model->getKeyName())->all();
                foreach (array_diff($keys, $known) as $key) {
                    $stub = $model->newInstance()->setAttribute($model->getKeyName(), $key);
                    $status = $this->sync($stub, reload: true, dry: $dry);
                    if ($status === 'removed') {
                        $counts['removed']++;
                    }
                }
            }
        }

        return $counts;
    }

    public function rebuild(Model $model, int $chunk, string $action): int
    {
        $type = $model->getMorphClass();
        $lock = Cache::lock('semantica:build:'.$type, 86400);
        if (! $lock->get()) {
            throw new RuntimeException('Another rebuild is running.');
        }
        try {
            $target = $this->locked($type, function () use ($type, $action) {
                $state = self::state($type);
                $row = $state->first();
                $pending = Generation::from($row->building ?? null);
                if ($action === 'abort' || $action === 'cleanup') {
                    $field = $action === 'abort' ? 'building' : 'previous';
                    $old = Generation::from($row->$field ?? null);
                    if ($old) {
                        DB::transaction(function () use ($state, $old, $field) {
                            Embedding::where('generation', $old->id)->delete();
                            DB::table('semantica_changes')->where('generation', $old->id)->delete();
                            if ($old->driver === 'hnsw') {
                                DB::statement('DROP INDEX IF EXISTS '.$old->indexName());
                            }
                            $state->update([$field => null] + ($field === 'building' ? ['checkpoint' => null] : []));
                        });
                    }

                    return null;
                }
                if ($action === 'rollback') {
                    if ($pending || empty($row->previous)) {
                        throw new RuntimeException('Need a previous generation and no pending rebuild.');
                    }
                    $state->update(['active' => $row->previous, 'previous' => $row->active]);

                    return null;
                }
                if ($action === 'resume') {
                    if (! $pending) {
                        throw new RuntimeException('No pending rebuild.');
                    }
                    $pending->check();

                    return $pending;
                }
                if ($pending) {
                    throw new RuntimeException('Pending rebuild. Use --resume or --abort.');
                }
                if (! empty($row->previous)) {
                    throw new RuntimeException('Review and --cleanup the previous generation before rebuilding.');
                }
                $target = Generation::create($this->service);
                $state->updateOrInsert(['type' => $type], ['building' => $target->encode(), 'checkpoint' => null]);

                return $target;
            });
            if (! $target) {
                return 0;
            }
            $state = self::state($type);
            $last = (clone $state)->value('checkpoint');
            $source = $model->newQuery();
            if ($last !== null) {
                $source->where($model->getKeyName(), '>', $last);
            }
            $provider = $this->service->forProfile($target->profile);
            foreach ($source->lazyById($chunk)->chunk($chunk) as $records) {
                $rows = [];
                foreach ($records as $record) {
                    $text = EmbeddingService::text($record);
                    if ($text === '') {
                        continue;
                    }
                    $rows[] = [
                        'generation' => $target->id,
                        'embeddable_type' => $type,
                        'embeddable_id' => (string) $record->getKey(),
                        'fingerprint' => hash('sha256', $text),
                        'embedding' => json_encode($provider->generateEmbedding($text), JSON_THROW_ON_ERROR),
                    ];
                }
                // Commit rows and their cursor together. Provider calls stay outside the transaction.
                DB::transaction(function () use ($rows, $state, $records) {
                    foreach (array_chunk($rows, 100) as $batch) {
                        Embedding::insert(array_map(fn ($row) => $row + ['created_at' => now(), 'updated_at' => now()], $batch));
                    }
                    $state->update(['checkpoint' => ($records->last() ?? throw new RuntimeException('Empty batch'))->getKey()]);
                });
            }
            $target->prepare();
            $target->verify();
            // Drain edits without holding the writer lock during provider requests.
            while (true) {
                $change = $this->locked($type, function () use ($state, $target) {
                    $changes = DB::table('semantica_changes')->where('generation', $target->id);
                    $change = $changes->first();
                    if ($change === null) {
                        $current = $state->firstOrFail();
                        if (Generation::from($current->building)?->id !== $target->id) {
                            throw new RuntimeException('Rebuild ownership changed.');
                        }
                        $state->update(['previous' => $current->active, 'active' => $target->encode(), 'building' => null, 'checkpoint' => null]);
                    }

                    return $change;
                });
                if ($change === null) {
                    break;
                }
                $this->write($target, $type, $change->key, $model->newQuery()->whereKey($change->key)->first());
                // Only acknowledge the revision just replayed. A new edit or crash leaves work pending.
                DB::table('semantica_changes')->where('generation', $target->id)->where('key', $change->key)->where('revision', $change->revision)->delete();
            }

            return Embedding::where('generation', $target->id)->count();
        } finally {
            $lock->release();
        }
    }
}
