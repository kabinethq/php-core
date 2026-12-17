<?php

namespace Kabinet\Table;

use DateTimeImmutable;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Dates;

/**
 * `filter[date]=2026-12-09`: one day, picked in a calendar. With `week()` the day stands for its week,
 * Monday to Sunday: the value is that Monday (`2026-12-07`), and a day column matches the whole week.
 */
class DateFilter extends Filter
{
    private bool $week = false;

    public function week(): static
    {
        $this->week = true;

        return $this;
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        if ($this->week) {
            $schema['props']['week'] = true;
        }

        return $schema;
    }

    /** The day, or with `week` its week's Monday: what a custom source gets. */
    public function parse(mixed $value, array $depends): string
    {
        Dates::isDay($value) || throw new InvalidArgumentException('Must be a date (YYYY-MM-DD).');

        return $this->week ? (new DateTimeImmutable($value))->modify('monday this week')->format('Y-m-d') : $value;
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        $day = $this->parse($value, $depends);
        $this->where($query, $day, function () use ($query, $day) {
            if (! $this->week) {
                Backend::queries()->where($query, $this->key, '=', $day);

                return;
            }
            Backend::queries()->where($query, $this->key, '>=', $day);
            Backend::queries()->where($query, $this->key, '<', (new DateTimeImmutable($day))->modify('+7 days')->format('Y-m-d'));
        });
    }
}
