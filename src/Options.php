<?php

namespace Kabinet;

use BackedEnum;
use Closure;

/**
 * Fixed choices for `Select`, `BadgeColumn` and `SelectFilter`: a value => label list, an enum, or the
 * options as the schema carries them, which may say when they apply (`depends`); or a closure that returns
 * any of these, read each time the options are needed, for options from the database.
 */
final class Options
{
    /**
     * `[{ "value": "draft", "label": "Draft" }, …]`, as a schema carries them.
     *
     * @param  array<string|int, string|array>|class-string<BackedEnum&HasLabel>|Closure(): array  $options
     */
    public static function schema(array|string|Closure $options): array
    {
        if ($options instanceof Closure) {
            $options = $options();
        }
        if (is_string($options)) {
            return array_map(fn (BackedEnum&HasLabel $case) => ['value' => (string) $case->value, 'label' => $case->label()], $options::cases());
        }
        if (is_array(reset($options))) {
            return array_map(fn (array $option) => [...$option, 'value' => (string) $option['value']], $options);
        }

        return array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => $label], array_keys($options), $options);
    }

    /**
     * A stored value as an option's value: a string, as the schema's options are, so an int column's `1` matches `"1"`.
     */
    public static function value(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }
        if ($value instanceof \JsonSerializable) {
            $value = $value->jsonSerialize();
        }

        return is_int($value) || is_float($value) ? (string) $value : $value;
    }

    /**
     * Every option's value as the client sends it back, in a query string or a JSON body.
     *
     * @param  array<string|int, string>|class-string<BackedEnum&HasLabel>  $options
     * @return list<string>
     */
    public static function values(array|string|Closure $options): array
    {
        return array_map(fn (array $option) => (string) $option['value'], self::schema($options));
    }

    /**
     * The values of the options that apply to the parents' values `depends`: an option without
     * `depends` always does; one with it when every parent's value is listed, so a blank parent
     * allows none of them.
     *
     * @param  array<string, string>  $depends  see `Dependencies::of`
     * @return list<string>
     */
    public static function matching(array|string|Closure $options, array $depends): array
    {
        $matching = array_filter(self::schema($options), function (array $option) use ($depends) {
            foreach ($option['depends'] ?? [] as $parent => $values) {
                if (! in_array($depends[$parent] ?? null, $values, true)) {
                    return false;
                }
            }

            return true;
        });

        return array_values(array_map(fn (array $option) => $option['value'], $matching));
    }

    /**
     * The parents the options' `depends` name, so the panel can check them against `depends_on`.
     *
     * @return list<string>
     */
    public static function parents(array|string|Closure $options): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (array $option) => array_keys($option['depends'] ?? []), self::schema($options)))));
    }
}
