<?php

namespace Kabinet\Source;

use Kabinet\Backend;
use Kabinet\Key;
use Kabinet\Resource;
use Kabinet\Table\ListQuery;

/**
 * A resource's model (`Resource::MODEL`) as its source, through the adapter's ports (`Queries`,
 * `Records`): the ORM's model or entity. Every read goes through the resource's `query` and policy
 * `scope`, so what only a model has keeps working: the scope, a filter's or a column's own query,
 * related titles, the trash, record versions.
 */
final class ModelSource implements Lists, Finds, Writes, Deletes
{
    public function __construct(private readonly Resource $resource) {}

    /** The table narrows the query itself (`Table::apply`): `query` may be as the client sent it. */
    public function list(ListQuery $query, object $user): Page
    {
        $table = $this->resource->extendedTable()->for($user);
        $records = $this->resource->listed($user, $query);
        $summaries = (array) $table->summaries($records);
        if ($query->perPage === null) {
            // One more than allowed: the core refuses a list over the limit, not cuts it.
            return new Page(Backend::queries()->take($records, Page::LIMIT + 1), summaries: $summaries);
        }
        [$page, $total] = Backend::queries()->page($records, $query->perPage, $query->page);

        return new Page($page, $total, $summaries);
    }

    /**
     * A deleted record is still found, to be restored or purged by its key: only lists leave it out.
     * `lock`: its row is locked (`FOR UPDATE`) until the transaction ends, so its version can't
     * change between check and write.
     */
    public function find(string $key, object $user, bool $lock = false): ?object
    {
        $query = $this->resource->query();
        if ($lock) {
            Backend::queries()->lock($query);
        }
        if ($this->resource->softDeletes()) {
            Backend::queries()->trashed($query, 'with');
        }

        return Key::find($this->resource->scope($user, $query), $key);
    }

    /**
     * ponytail: one query per key, as `Queries` has no `whereIn`; model-to-model columns read through
     * `Relations` in one query instead. Add `Queries::findMany` when `to()` a model resource gets common.
     */
    public function findMany(array $keys, object $user): array
    {
        return array_values(array_filter(array_map(fn (string $key) => $this->find($key, $user), $keys)));
    }

    public function key(object $record): string
    {
        return Backend::records()->key($record);
    }

    public function values(object $record): array
    {
        return Backend::records()->values($record);
    }

    /** `values` on a new record with the resource's presets, read back as stored (`INSERT … RETURNING *`). */
    public function create(array $values, object $user): object
    {
        $record = $this->resource->newRecord($user);
        $this->save($record, $values);

        return $record;
    }

    /** Read back as stored: the new version is the stored row's, not the values the save was given. */
    public function update(object $record, array $values, object $user): void
    {
        $this->save($record, $values);
    }

    /** Into the trash of a soft-deleting model; for good otherwise (`Resource::delete` purges with `force`). */
    public function delete(object $record, object $user): void
    {
        Backend::records()->delete($record, force: false);
    }

    private function save(object $record, array $values): void
    {
        Backend::records()->fill($record, $values);
        Backend::records()->save($record);
        Backend::records()->refresh($record);
    }
}
