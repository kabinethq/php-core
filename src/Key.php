<?php

namespace Kabinet;

/**
 * A record key on the wire: an opaque JSON string. Only the model knows what it means, and a key it
 * can't read names nothing. One reader for record routes, `ids`, foreign keys and option values,
 * so they all agree on which spelling names a record (`Queries::find`).
 */
final class Key
{
    /** The record `key` names in `query` (already scoped), or null. */
    public static function find(object $query, mixed $key): ?object
    {
        return Backend::queries()->find($query, $key);
    }

    /**
     * The keys of the records `query` matches, in its order, as the client gets them.
     *
     * @return list<string>
     */
    public static function all(object $query): array
    {
        return Backend::queries()->keys($query);
    }

    /** The record's key as the client gets it. */
    public static function of(object $record): string
    {
        return Backend::records()->key($record);
    }

    /**
     * One key made of several parts, such as a customer and a month for a row of a report: any
     * characters in any part, `parts` gives them back. Opaque to the client, as every key is.
     */
    public static function compose(string $part, string ...$parts): string
    {
        // A part's own `:` is encoded, so the separator splits only between parts.
        return implode(':', array_map(rawurlencode(...), [$part, ...$parts]));
    }

    /**
     * The parts of a key `compose` made. A key sent by a client is unchecked: a source matches the
     * parts against its rows, and one with the wrong number of them names nothing.
     *
     * @return list<string>
     */
    public static function parts(string $key): array
    {
        return array_map(rawurldecode(...), explode(':', $key));
    }

    /** A random (version 4) UUID, for ids the panel makes itself: downloads. */
    public static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    public static function isUuid(string $value): bool
    {
        return preg_match('/^[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12}$/D', $value) === 1;
    }
}
