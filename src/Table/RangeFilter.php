<?php

namespace Kabinet\Table;

use InvalidArgumentException;
use Kabinet\Backend;

/**
 * `filter[price][min]=100&filter[price][max]=500`; either end may be left out.
 *
 * ponytail: integer columns only, like the demo's price; a decimal column needs the column's type here.
 */
class RangeFilter extends Filter
{
    /** @return array{min: ?int, max: ?int} */
    public function parse(mixed $value, array $depends): array
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException('Must be a range: [min] and/or [max].');
        }

        $range = ['min' => null, 'max' => null];
        foreach (array_filter($value, fn ($bound) => $bound !== null) as $end => $bound) {
            $bound = self::integer($bound) ?? throw new InvalidArgumentException('Must be a number.');
            array_key_exists($end, $range) || throw new InvalidArgumentException("Unknown range end `$end`; use min or max.");
            $range[$end] = $bound;
        }

        return $range;
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        $range = $this->parse($value, $depends);
        // Only once every end is valid, so a bad one leaves the query unchanged. An empty range matches everything.
        $this->where($query, $range, function () use ($query, $range) {
            foreach (['min' => '>=', 'max' => '<='] as $end => $operator) {
                if ($range[$end] !== null) {
                    Backend::queries()->where($query, $this->key, $operator, $range[$end]);
                }
            }
        });
    }

    /** An integer as JSON writes it: "1.5", "1e2" and "007" are not; neither is one out of range. */
    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (! is_string($value) || ! preg_match('/^-?(0|[1-9][0-9]*)$/', $value)) {
            return null;
        }
        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }
}
