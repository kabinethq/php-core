<?php

namespace Kabinet;

/**
 * A record's `version`: a fingerprint of its row as the database stores it, every column, not just
 * the fields shown. No column and no clock: `updated_at` has a second's precision and may not be set.
 * A row back at its old values has its old version again, which is no conflict.
 */
final class Version
{
    public const CONFLICT = 'This record was changed by someone else.';

    /**
     * Only for a record as read from the database: after a save, a model may hold the values it was
     * given, not the stored ones (`12.5` for a `numeric(10,2)`'s `12.50`), so refresh it first.
     */
    public static function of(object $record): string
    {
        $row = Backend::records()->stored($record);
        ksort($row);

        // serialize, not JSON: it keeps types (`1` vs `"1"`) and takes any bytes. Keyed: the row holds
        // columns the user may not see, and a plain hash would let them test guesses of those offline.
        return Backend::signature(serialize($row));
    }

    /** A custom source's record (`Source\Finds`), which has no stored row: of its values as the source reads them. */
    public static function ofValues(array $values): string
    {
        ksort($values);

        return Backend::signature(serialize($values));
    }
}
