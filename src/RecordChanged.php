<?php

namespace Kabinet;

/**
 * The panel changed a record: one per record, for a create, an update, a delete, a restore or an
 * action. `before` and `after` are its form's values (every field, as the protocol shows them),
 * null where there is no record; a password an update set is `Password::CHANGED` in `after`. Listeners (`Kabinet::listen`) run inside the change's transaction:
 * what they write commits or rolls back with it.
 */
final class RecordChanged
{
    public function __construct(
        public readonly string $resource,
        public readonly string $key,
        public readonly Change $type,
        public readonly ?array $before,
        public readonly ?array $after,
        public readonly object $user,
        public readonly ?string $action = null,
    ) {}
}
