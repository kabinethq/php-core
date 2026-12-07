<?php

namespace Kabinet\Table;

use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Dates;

/**
 * `filter[created_at][from]=2026-12-01&filter[created_at][before]=2026-12-08`: from inclusive, before
 * exclusive, either may be left out. Days, or with `time()` moments: the client turns the days a user picks
 * into the moments they begin in the user's time zone. Days on a date-time column are the app's zone's.
 */
class DateRangeFilter extends Filter
{
    private bool $time = false;

    private ?string $timezone = null;

    public function time(): static
    {
        $this->time = true;

        return $this;
    }

    /** Moments, from days the user picks in this IANA zone, over the panel's (`Backend::timezone`). */
    public function timezone(string $zone): static
    {
        $this->timezone = Dates::zone($zone);

        return $this->time();
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        if ($this->time) {
            $schema['props']['time'] = true;
        }
        if ($this->timezone !== null) {
            $schema['props']['timezone'] = $this->timezone;
        }

        return $schema;
    }

    /** @return array{from: ?string, before: ?string} as the column compares them */
    public function parse(mixed $value, array $depends): array
    {
        if (! is_array($value) || array_is_list($value)) {
            throw new InvalidArgumentException('Must be a range: [from] and/or [before].');
        }
        $range = ['from' => null, 'before' => null];
        foreach (array_filter($value, fn ($bound) => $bound !== null && $bound !== '') as $end => $bound) {
            array_key_exists($end, $range) || throw new InvalidArgumentException("Unknown range end `$end`; use from or before.");
            if ($this->time) {
                Dates::isMoment($bound) || throw new InvalidArgumentException('Must be a date and time (ISO 8601 in UTC).');
                $range[$end] = Dates::stored($bound);
            } else {
                Dates::isDay($bound) || throw new InvalidArgumentException('Must be a date (YYYY-MM-DD).');
                $range[$end] = $bound;
            }
        }

        return $range;
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        $range = $this->parse($value, $depends);
        // Only once both ends are valid, so a bad one leaves the query unchanged. An empty range matches everything.
        $this->where($query, $range, function () use ($query, $range) {
            foreach (['from' => '>=', 'before' => '<'] as $end => $operator) {
                if ($range[$end] !== null) {
                    Backend::queries()->where($query, $this->key, $operator, $range[$end]);
                }
            }
        });
    }
}
