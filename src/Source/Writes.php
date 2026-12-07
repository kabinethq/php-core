<?php

namespace Kabinet\Source;

/**
 * A source that creates and updates. `values` are the form's, checked by it: only writable fields,
 * in the column types the fields store. A transaction is the source's own business; the panel tells
 * the listeners (a change log, realtime) once a write returned.
 */
interface Writes
{
    /** Stores a new record and returns it, as `Finds` reads it. */
    public function create(array $values, object $user): object;

    public function update(object $record, array $values, object $user): void;
}
