<?php

namespace Kabinet\Ports;

use Closure;

/**
 * A list query: narrowed, ordered and read. A query is the framework's own builder, which the core
 * only hands back here and to the app's closures (a scope, a metric, a standalone action).
 * Client values reach the database only as bound parameters.
 */
interface Queries
{
    /** Every live record of `model`. */
    public function query(string $model): object;

    /** The model the query lists. */
    public function model(object $query): string;

    public function where(object $query, string $column, string $operator, mixed $value): void;

    /** `conditions(group)`'s conditions in one group of their own, so an `or` inside can't reach past it. */
    public function group(object $query, Closure $conditions): void;

    /** `column` holds `term` as a substring, ignoring case; `%`, `_` and `\` in `term` are literal. */
    public function contains(object $query, string $column, string $term): void;

    /**
     * Any of `columns` contains `term` (as `contains`), or the record's key is `term` exactly. A
     * dotted column (`category.name`) is a related record's, found among those `scope` allows.
     *
     * @param  list<string>  $columns
     * @param  Closure(object): object  $scope  narrows a related model's query
     */
    public function search(object $query, string $term, array $columns, Closure $scope): void;

    /**
     * A dotted column (`topic.title`) is a to-one related record's: as a subquery per row over the related
     * records `scope` allows, so one the user may not see sorts as null, as its cell shows; nulls where the
     * database puts them.
     *
     * @param  null|Closure(object): object  $scope  narrows the related model's query
     */
    public function orderBy(object $query, string $column, bool $descending = false, ?Closure $scope = null): void;

    public function orderByKey(object $query): void;

    /** A copy of the query without its order: databases refuse an aggregate with ORDER BY and no GROUP BY. */
    public function unordered(object $query): object;

    public function copy(object $query): object;

    /** Its rows are locked until the transaction ends. */
    public function lock(object $query): void;

    /** `with`: records in the trash too; `only`: just them. */
    public function trashed(object $query, string $which): void;

    /**
     * The record `key` names among those the query matches, or null. A key is the record's own
     * spelling of it as a string (`Records::key`); anything else names nothing, and never reaches
     * the database unchecked.
     */
    public function find(object $query, mixed $key): ?object;

    /** @return list<string> the keys of the matching records, in the query's order */
    public function keys(object $query): array;

    /** @return array{list<object>, int} one page of records and the total matching */
    public function page(object $query, int $perPage, int $page): array;

    /** @return list<object> the first `limit` records */
    public function take(object $query, int $limit): array;

    /** @return iterable<object> every record, read in chunks */
    public function each(object $query): iterable;

    /** `function` (`sum`, `avg`) of `column` over the matching rows; null over none. */
    public function aggregate(object $query, string $function, string $column): mixed;

    public function count(object $query): int;

    /** @return array<string|int, int> how many rows have each value of `column`, by the stored value */
    public function countBy(object $query, string $column): array;
}
