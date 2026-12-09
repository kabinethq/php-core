<?php

namespace Kabinet\Tests\Fakes;

use BadMethodCallException;
use Closure;
use Kabinet\Ports\Records;
use stdClass;
use Throwable;

/** Records as plain objects: a record's properties are its row, and one with an `id` is stored. */
final class FakeRecords implements Records
{
    /** @var array<string, bool> what `nullable` answers for every record */
    public array $nullable = [];

    /** @var list<string> columns `isInteger` answers true for */
    public array $integers = [];

    /** @var array<string, list<mixed>> values another row already holds, by column (`taken`) */
    public array $taken = [];

    /** @var array<string, mixed>|null the `where` the last `taken` was asked with */
    public ?array $takenWhere = null;

    public function make(string $model): object
    {
        return new stdClass;
    }

    public function key(object $record): string
    {
        return (string) $record->id;
    }

    public function keyName(string|object $model): string
    {
        return 'id';
    }

    public function exists(object $record): bool
    {
        return isset($record->id);
    }

    public function values(object $record): array
    {
        return get_object_vars($record);
    }

    public function stored(object $record): array
    {
        return get_object_vars($record);
    }

    public function has(object $record, string $column): bool
    {
        return property_exists($record, $column);
    }

    public function get(object $record, string $column): mixed
    {
        return $record->{$column} ?? null;
    }

    public function fill(object $record, array $values): void
    {
        foreach ($values as $column => $value) {
            $record->{$column} = $value;
        }
    }

    public function nullable(object $record): array
    {
        return $this->nullable;
    }

    public function isInteger(object $record, string $column): bool
    {
        return in_array($column, $this->integers, true);
    }

    public function taken(string $model, string $column, mixed $value, ?object $except, array $where = []): bool
    {
        $this->takenWhere = $where;

        return in_array($value, $this->taken[$column] ?? [], true);
    }

    public function onPurge(string $model, Closure $purged): void {}

    public function transaction(Closure $work): mixed
    {
        return $work();
    }

    public function trashed(object $record): bool
    {
        return false;
    }

    /** The object is its row: there is nothing more to write or read back. */
    public function save(object $record): void {}

    public function refresh(object $record): void {}

    public function fresh(object $record): ?object
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function delete(object $record, bool $force): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function restore(object $record): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function softDeletes(string $model): bool
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function afterCommit(Closure $then): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function inUse(Throwable $failure): bool
    {
        throw new BadMethodCallException(__METHOD__);
    }
}
