<?php

namespace Kabinet;

use LogicException;

/**
 * What a field or filter depends on (`depends_on`): the parents' values it reads, and the startup
 * check that parents exist and never depend back on their children.
 */
final class Dependencies
{
    /**
     * The parents' values among `values`, as the client sends them in `depends[...]`: strings, and a
     * blank one is no value. Only `keys` are read: a client can't narrow by what isn't declared.
     *
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    public static function of(mixed $values, array $keys): array
    {
        $depends = [];
        foreach ($keys as $key) {
            $value = is_array($values) ? ($values[$key] ?? null) : null;
            // A form's record holds ints where the wire has strings; anything else (a list, a bool) names nothing.
            if (is_int($value) || (is_string($value) && $value !== '')) {
                $depends[$key] = (string) $value;
            }
        }

        return $depends;
    }

    /**
     * Fails unless every reference in `graph` names one of its keys and no chain of references comes
     * back to where it started.
     *
     * @param  array<string, list<string>>  $graph  key => the keys it refers to
     * @param  string  $what  `field` or `filter`, for the message
     */
    public static function validate(array $graph, string $where, string $what): void
    {
        foreach ($graph as $key => $references) {
            foreach ($references as $reference) {
                isset($graph[$reference]) || throw new LogicException("{$where} {$what} `{$key}`: no {$what} `{$reference}` to depend on.");
            }
        }
        foreach (array_keys($graph) as $key) {
            self::walk($graph, $key, [], $where, $what);
        }
    }

    /** Depth-first along the references from `key`; `path` is how it got there. */
    private static function walk(array $graph, string $key, array $path, string $where, string $what): void
    {
        if (in_array($key, $path, true)) {
            throw new LogicException("{$where} {$what} `{$path[0]}`: depends on itself through `".implode('` → `', [...$path, $key]).'`.');
        }
        foreach ($graph[$key] as $reference) {
            self::walk($graph, $reference, [...$path, $key], $where, $what);
        }
    }
}
