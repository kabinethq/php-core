<?php

namespace Kabinet\Ports;

use Closure;
use Throwable;

/**
 * One record of a model: read, written, deleted, inside the framework's transactions. A model is a
 * class name (the ORM's model or entity), a record an instance of it; the core never
 * looks inside either.
 */
interface Records
{
    /** A new, unsaved record of `model`. */
    public function make(string $model): object;

    /** The record's key as the client gets it: a string, whatever the column holds. */
    public function key(object $record): string;

    /** The key column's name, of a model or of a record's model. */
    public function keyName(string|object $model): string;

    /** Whether the record is stored, not just made. */
    public function exists(object $record): bool;

    /** The record's columns as the client may get them: the model's hidden ones left out, casts applied. */
    public function values(object $record): array;

    /** The row as the database stores it, every column: for versions and stored file paths. */
    public function stored(object $record): array;

    /** Whether `column` already has a value on the record: a preset, a model default. */
    public function has(object $record, string $column): bool;

    public function get(object $record, string $column): mixed;

    /** Sets columns without saving, whatever the model guards. */
    public function fill(object $record, array $values): void;

    public function save(object $record): void;

    /** Reads the record again from its row, in place. */
    public function refresh(object $record): void;

    /** The record read again from its row, in the trash too; null when the row is gone. */
    public function fresh(object $record): ?object;

    /** Into the trash, or for good with `force` (a model without a trash always deletes for good). */
    public function delete(object $record, bool $force): void;

    /** Out of the trash. */
    public function restore(object $record): void;

    /** Whether the record is in the trash. */
    public function trashed(object $record): bool;

    /** Whether deleting `model`'s records puts them in the trash. */
    public function softDeletes(string $model): bool;

    /** @return array<string, bool> column => whether it takes null, for the record's table */
    public function nullable(object $record): array;

    /** Whether `column` holds integers only. */
    public function isInteger(object $record, string $column): bool;

    /**
     * Whether another row of `model`'s table than `except` has `value` in `column`, trash included; with `where`
     * (column => value, null for none), only among the rows that hold those values.
     *
     * @param  array<string, mixed>  $where
     */
    public function taken(string $model, string $column, mixed $value, ?object $except, array $where = []): bool;

    /** Calls `purged` with every record of `model` deleted for good, by whatever path. */
    public function onPurge(string $model, Closure $purged): void;

    /** Runs `work` in a transaction (a savepoint inside another) and returns what it returns. */
    public function transaction(Closure $work): mixed;

    /** Runs `then` once the current transaction commits, or now outside one. */
    public function afterCommit(Closure $then): void;

    /** Whether `failure` is the database keeping a row other rows still point at. */
    public function inUse(Throwable $failure): bool;
}
