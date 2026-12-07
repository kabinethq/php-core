<?php

namespace Kabinet;

/**
 * A model's policy as a query condition (concept §16.2): the records `view` allows, which the
 * adapter reads from the framework's policy (`Access::scope`). Fails closed without one.
 */
final class Scope
{
    public static function of(object $user, object $query): object
    {
        return Backend::access()->scope($user, $query);
    }
}
