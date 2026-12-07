<?php

namespace Kabinet\Tests\Fakes;

use Kabinet\Http\HttpError;
use Kabinet\Ports\Access;
use Throwable;

/** A policy that allows everything and scopes nothing out; a user's key is their `id`. */
final class FakeAccess implements Access
{
    public function allows(object $user, string $ability, string|object $subject): bool
    {
        return true;
    }

    public function denial(object $user, string $ability, object $record): ?string
    {
        return null;
    }

    public function scope(object $user, object $query): object
    {
        return $query;
    }

    public function id(object $user): string
    {
        return (string) $user->id;
    }

    public function refusal(Throwable $failure): ?HttpError
    {
        return null;
    }
}
