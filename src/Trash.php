<?php

namespace Kabinet;

use Throwable;

/**
 * What deleting a record may run into: it is already in the trash (a soft-deleting model), it is
 * not, or the database keeps it because other rows still point at it.
 */
final class Trash
{
    /** Bulk failure reasons, as one record's endpoints say them (409). */
    public const MESSAGES = [
        'deleted' => 'This record is deleted.',
        'not_deleted' => 'This record is not deleted.',
        'in_use' => 'This record is in use.',
    ];

    public static function holds(object $record): bool
    {
        return Backend::records()->trashed($record);
    }

    /**
     * Why `record` can't take a command that wants it in the trash (`true`), live (`false`) or
     * either (null): `deleted`, `not_deleted`, or null when it can.
     */
    public static function refusal(object $record, ?bool $trashed): ?string
    {
        return match (true) {
            $trashed === false && self::holds($record) => 'deleted',
            $trashed === true && ! self::holds($record) => 'not_deleted',
            default => null,
        };
    }

    /** A foreign key kept the row: nothing changed, and the user can't fix it by retrying. */
    public static function inUse(Throwable $failure): bool
    {
        return Backend::records()->inUse($failure);
    }
}
