<?php

namespace Dgtlss\Semantica;

use Dgtlss\Semantica\Services\SearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use InvalidArgumentException;

/** @template T of Model */
final class SearchBuilder
{
    private int $take = 10;

    private ?float $minimum = null;

    /** @param Builder<T> $scope */
    public function __construct(private Builder $scope, private string $query, private float $weight = 0.0, private ?Model $source = null)
    {
        if ($weight > 0) {
            $this->minimum = 0;
        }
    }

    public function __clone()
    {
        $this->scope = clone $this->scope;
    }

    /** @return $this */
    public function where(mixed ...$args): self
    {
        $this->scope->where(...$args);

        return $this;
    }

    /** @param callable(Builder<T>):mixed $filter
     * @return $this */
    public function filter(callable $filter): self
    {
        $filter($this->scope);

        return $this;
    }

    /** @return $this */
    public function threshold(float $value): self
    {
        $this->minimum = self::fraction($value);

        return $this;
    }

    /** @return $this */
    public function keywordWeight(float $value): self
    {
        if ($this->source) {
            throw new InvalidArgumentException('Recommendations use stored vectors only.');
        }
        $this->weight = self::fraction($value);

        return $this;
    }

    private static function fraction(float $value): float
    {
        if (! is_finite($value) || $value < 0 || $value > 1) {
            throw new InvalidArgumentException('Expected a fraction from 0 to 1.');
        }

        return $value;
    }

    /** @return $this */
    public function limit(int $limit): self
    {
        if ($limit < 1 || $limit > 100) {
            throw new InvalidArgumentException('Limit must be between 1 and 100.');
        }
        $this->take = $limit;

        return $this;
    }

    /** @return list<array{model:Model,similarity:float,passage?:string,part?:int}> */
    public function hits(): array
    {
        return $this->run($this->take, false)['hits'];
    }

    /** @return Collection<int,Model> */
    public function get(): Collection
    {
        return new Collection(array_column($this->hits(), 'model'));
    }

    /** @return LengthAwarePaginator<int,Model> */
    public function paginate(int $perPage = 15, string $pageName = 'page', ?int $page = null): LengthAwarePaginator
    {
        $page ??= LengthAwarePaginator::resolveCurrentPage($pageName);
        if ($perPage < 1 || $perPage > 100 || $page < 1) {
            throw new InvalidArgumentException('Expected a positive page and 1–100 results per page.');
        }
        $result = $this->run($perPage * $page, true);
        $items = array_column(array_slice($result['hits'], ($page - 1) * $perPage, $perPage), 'model');

        return new LengthAwarePaginator($items, $result['total'], $perPage, $page, ['path' => LengthAwarePaginator::resolveCurrentPath(), 'pageName' => $pageName]);
    }

    /** @return array{hits:list<array{model:Model,similarity:float,passage?:string,part?:int}>,total:int} */
    private function run(int $limit, bool $paginate): array
    {
        return app(SearchService::class)->rank($this->query, $this->scope, $limit, $this->minimum, $this->weight, $paginate, $this->source);
    }
}
