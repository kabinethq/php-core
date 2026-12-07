<?php

namespace Kabinet\Ports;

use Closure;

/** A model's belongs-to relationships, named as the model names them (`category`). */
interface Relations
{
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

    /** The related record loaded for `record`, or null: none, or one the scope left out. */
    public function loaded(object $record, string $relation): ?object;
}
