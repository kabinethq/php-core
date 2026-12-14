<?php

namespace Kabinet;

/** A key inside a JSON column, `options->sip`: the column's name, then the path's steps. */
final class JsonKey
{
    public static function is(string $key): bool
    {
        return str_contains($key, '->');
    }

    /** What `values`, a record's by column, hold at `key`: a JSON column decoded, as stored or as the model casts it. */
    public static function read(array $values, string $key): mixed
    {
        if (array_key_exists($key, $values) || ! self::is($key)) {
            return $values[$key] ?? null;
        }
        [$column, $path] = explode('->', $key, 2);
        $value = $values[$column] ?? null;
        $value = is_string($value) ? json_decode($value, true) : $value;
        foreach (explode('->', $path) as $step) {
            $value = is_array($value) ? $value[$step] ?? null : (is_object($value) ? $value->{$step} ?? null : null);
        }

        return $value;
    }
}
