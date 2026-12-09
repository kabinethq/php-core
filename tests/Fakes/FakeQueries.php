<?php

namespace Kabinet\Tests\Fakes;

use BadMethodCallException;
use Closure;
use Kabinet\Ports\Queries;

/** A query is an object naming its model; narrowing and ordering it change nothing, and `count` says what the test set. */
final class FakeQueries implements Queries
{
    /** What `count` answers for any query. */
    public int $count = 0;

    public function query(string $model): object
    {
        return (object) ['model' => $model];
    }

    public function model(object $query): string
    {
        return $query->model;
    }

    public function where(object $query, string $column, string $operator, mixed $value): void {}

    public function group(object $query, Closure $conditions): void
    {
        $conditions($query);
    }

    public function contains(object $query, string $column, string $term): void {}

    public function search(object $query, string $term, array $columns, Closure $scope): void {}

    public function orderBy(object $query, string $column, bool $descending = false, ?Closure $scope = null): void {}

    public function orderByKey(object $query): void {}

    public function unordered(object $query): object
    {
        return clone $query;
    }

    public function copy(object $query): object
    {
        return clone $query;
    }

    public function count(object $query): int
    {
        return $this->count;
    }

    public function lock(object $query): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function trashed(object $query, string $which): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function find(object $query, mixed $key): ?object
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function keys(object $query): array
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function page(object $query, int $perPage, int $page): array
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function take(object $query, int $limit): array
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function each(object $query): iterable
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function aggregate(object $query, string $function, string $column): mixed
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function countBy(object $query, string $column): array
    {
        throw new BadMethodCallException(__METHOD__);
    }
}
