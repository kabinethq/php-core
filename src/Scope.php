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

    /** @var array<class-string, class-string<Resource>> the resource whose records are a model's, the first registered */
    private static array $resources = [];

    /** @var array<class-string<Resource>, true> */
    private static array $registered = [];

    /** @internal `Kabinet::resource`: links lead to registered resources only. */
    public static function register(Resource $resource): void
    {
        self::$registered[$resource::class] = true;
        if ($resource->hasModel()) {
            self::$resources[$resource::MODEL] ??= $resource::class;
        }
    }

    public static function isRegistered(Resource $resource): bool
    {
        return isset(self::$registered[$resource::class]);
    }

    /**
     * The registered resource that shows `record`, a model's: the first one of its model, or of the model it extends
     * (an ORM's proxy).
     *
     * @return class-string<Resource>|null
     */
    public static function resourceOf(object $record): ?string
    {
        if (isset(self::$resources[$record::class])) {
            return self::$resources[$record::class];
        }
        foreach (self::$resources as $model => $resource) {
            if ($record instanceof $model) {
                return $resource;
            }
        }

        return null;
    }

    /** @internal `Kabinet::resource`: `model` is a registered resource's, so its related records keep to its policy. */
    public static function show(string $model): void
    {
        self::$shown[$model] = true;
    }
}
