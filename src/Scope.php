<?php

namespace Kabinet;

/**
 * A model's policy as a query condition (concept §16.2): the records `view` allows, which the
 * adapter reads from the framework's policy (`Access::scope`). Fails closed without one.
 */
final class Scope
{
    /**
     * @var array<class-string, true> the models a registered resource shows: process-wide, as the
     * backend is (`Backend`), and only ever added to, so registering in any order is the same
     */
    private static array $shown = [];

    public static function of(object $user, object $query): object
    {
        return Backend::access()->scope($user, $query);
    }

    /**
     * A related model's records `user` may see from the record they hang off: through the model's policy when a
     * resource shows the model, as everywhere it is listed; a model no resource shows (a post's author, a
     * comment's file) has no list of its own to keep to, so its records are seen through their owner, unscoped.
     */
    public static function related(object $user, object $query): object
    {
        return isset(self::$shown[Backend::queries()->model($query)]) ? self::of($user, $query) : $query;
    }

    /** @internal `Kabinet::resource`: `model` is a registered resource's, so its related records keep to its policy. */
    public static function show(string $model): void
    {
        self::$shown[$model] = true;
    }
}
