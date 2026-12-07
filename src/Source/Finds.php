<?php

namespace Kabinet\Source;

/**
 * A source whose rows have keys: they open (view, edit), and other resources select them
 * (`RelationshipSelect::to`, `Column::to`). A key is an opaque string (`Kabinet\Key::compose` for
 * one made of several parts); one the source can't read names nothing.
 */
interface Finds
{
    /** The record `key` names among those `user` may see, or null. */
    public function find(string $key, object $user): ?object;

    /**
     * The records among `keys` that `user` may see, in any order: one call for a whole page.
     *
     * @param  list<string>  $keys
     * @return list<object>
     */
    public function findMany(array $keys, object $user): array;

    public function key(object $record): string;

    /** The record's values by column or field key, as the client may get them. */
    public function values(object $record): array;
}
