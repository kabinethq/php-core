<?php

namespace Kabinet\Ports;

use Closure;

/**
 * A model's relationships, named as the model names them: belongs-to (`category`), for selects, columns and
 * filters; and to-many (`orders`, `tags`), for relation managers.
 */
interface Relations
{
    /**
     * What to-many relation `relation` of `model` is, from the model's own metadata, or null when it is none:
     * the related model; whether it links existing records (many-to-many) or owns them (has-many, morph-many);
     * for has-many, the related model's attribute holding the owner's key; and optionally `keys`, the related model's
     * attributes that only say whose record it is (a morph's type and id), which a relation manager leaves out of its
     * columns; without it, the foreign key. `pivot`: true when a many-to-many relation's links hold values of their own
     * (a pivot table's columns, `Block::relation(pivot: …)`); absent or false when they can't.
     *
     * @return array{model: class-string, links: bool, foreign_key: ?string, keys?: list<string>, pivot?: bool}|null
     */
    public function many(string $model, string $relation): ?array;

    /** Whether `relation` of `model` is a to-one record the model's record owns: has-one or morph-one (Doctrine: an inverse one-to-one). */
    public function ownsOne(string $model, string $relation): bool;

    /** `parent`'s record in `relation` (`ownsOne`), or a new one tied to it, not yet saved. */
    public function one(object $parent, string $relation): object;

    /** Narrows `query` (of the related model) to `parent`'s related records. */
    public function within(object $query, object $parent, string $relation): object;

    /**
     * The attributes a new record related to `parent` gets: the owner's key, and a morph's type too.
     * None for many-to-many: those are attached once saved.
     *
     * @return array<string, mixed>
     */
    public function joining(object $parent, string $relation): array;

    /**
     * Links `records` to `parent` in a many-to-many relation, each link with the `pivot` values (by pivot column); one
     * already linked stays as it is.
     *
     * @param  list<object>  $records
     * @param  array<string, mixed>  $pivot
     */
    public function attach(object $parent, string $relation, array $records, array $pivot = []): void;

    /**
     * Sets the `values` (by pivot column) of the link between `parent` and `record` in a many-to-many relation
     * whose links hold values (`many`'s `pivot`).
     *
     * @param  array<string, mixed>  $values
     */
    public function updatePivot(object $parent, string $relation, object $record, array $values): void;

    /**
     * The pivot `columns` of the links between `parent` and each of `records`, in their order: null for one not linked.
     *
     * @param  list<object>  $records
     * @param  list<string>  $columns
     * @return list<array<string, mixed>|null>
     */
    public function pivots(object $parent, string $relation, array $records, array $columns): array;

    /** @param  list<object>  $records */
    public function detach(object $parent, string $relation, array $records): void;

    /** Every record of the model `relation` of `model` points at. */
    public function query(string $model, string $relation): object;

    /**
     * Loads the related records of everything `query` lists, in one query, among those `scope` allows.
     *
     * @param  Closure(object): object  $scope  narrows the related model's query
     */
    public function eagerLoad(object $query, string $relation, Closure $scope): void;

    /** Loads `record`'s related record, as `eagerLoad` does. */
    public function load(object $record, string $relation, Closure $scope): void;

    /**
     * The related record loaded for `record`, or null: none, or one the scope left out. A to-many relation's
     * records, as a list, in the scope's order.
     *
     * @return object|list<object>|null
     */
    public function loaded(object $record, string $relation): object|array|null;

    /** How a morph-to relation's `*_type` column names `model`: Eloquent's morph class (or its morph map alias); else the class. */
    public function morphType(string $model): string;
}
