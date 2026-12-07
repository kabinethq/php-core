<?php

namespace Kabinet\Ports;

use Kabinet\Http\HttpError;
use Throwable;

/**
 * Who the user is and what they may do: the framework's policies. Abilities are the protocol's
 * (`viewAny`, `create`, `view`, `update`, `delete`, `restore`, `forceDelete`), on a model or a record.
 */
interface Access
{
    public function allows(object $user, string $ability, string|object $subject): bool;

    /** Null when `user` may; otherwise the policy's reason, or `Forbidden` when it gives none. */
    public function denial(object $user, string $ability, object $record): ?string;

    /** The records of `query` that `user` may view: the policy as a query condition. Fails closed without one. */
    public function scope(object $user, object $query): object;

    /** The user's key as a string. */
    public function id(object $user): string;

    /** `failure` as an HTTP error when an app's code threw it in the framework's own way, such as `abort(409, '…')`; null otherwise. */
    public function refusal(Throwable $failure): ?HttpError;
}
