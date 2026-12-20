<?php

namespace Kabinet\Form;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Dates;

/**
 * The days a date field takes (`props.min_date`, `max_date`, `disabled_weekdays`): the picker offers no other, and a
 * save rejects one. Days are the user's as the picker shows them: in the field's zone, else the panel's.
 */
trait DateLimits
{
    /** Not before `date`: a day (`2026-12-01`), `'today'`, or the key of another field of the form, such as a start. */
    public function minDate(string $date): static
    {
        return $this->prop('min_date', self::limit($date));
    }

    /** Not after `date`: a day (`2026-12-31`), `'today'`, or the key of another field of the form, such as a deadline. */
    public function maxDate(string $date): static
    {
        return $this->prop('max_date', self::limit($date));
    }

    /**
     * Not on these days of the week: 0 is Sunday to 6 Saturday, as JavaScript's `getDay`.
     *
     * @param  list<int>  $days
     */
    public function disabledWeekdays(array $days): static
    {
        foreach ($days as $day) {
            is_int($day) && $day >= 0 && $day <= 6 || throw new InvalidArgumentException("Field `{$this->key}`: a weekday is 0 (Sunday) to 6 (Saturday).");
        }
        sort($days);
        // The protocol has no empty list: none is no prop.
        unset($this->props['disabled_weekdays']);

        return $days === [] ? $this : $this->prop('disabled_weekdays', array_values(array_unique($days)));
    }

    /** @return list<string> */
    public function limitFields(): array
    {
        $bounds = [$this->props['min_date'] ?? null, $this->props['max_date'] ?? null];

        return array_values(array_map(fn (array $bound) => $bound['field'], array_filter($bounds, is_array(...))));
    }

    public function limitError(mixed $value, array $values): ?string
    {
        $days = $value === null ? null : $this->days($value);
        if ($days === null) {
            return null;
        }
        [$first, $last] = $days;
        $min = $this->bound('min_date', $values);
        if ($min !== null && $last < $min[0]) {
            return $this->limitMessage('The :attribute field must be a date after or equal to :date.', ['date' => $min[0]]);
        }
        $max = $this->bound('max_date', $values);
        if ($max !== null && $first > $max[1]) {
            return $this->limitMessage('The :attribute field must be a date before or equal to :date.', ['date' => $max[1]]);
        }
        $disabled = $this->props['disabled_weekdays'] ?? [];
        for ($day = new DateTimeImmutable($first); $day->format('Y-m-d') <= $last; $day = $day->add(new DateInterval('P1D'))) {
            if (! in_array((int) $day->format('w'), $disabled, true)) {
                return null;
            }
        }

        return $this->limitMessage('The :attribute field must be on another day of the week.');
    }

    private static function limit(string $date): string|array
    {
        return $date === 'today' || Dates::isDay($date) ? $date : ['field' => $date];
    }

    /** @return ?array{string, string} the bound's days, as `days`; null for none, or another field that holds no date */
    private function bound(string $prop, array $values): ?array
    {
        $bound = $this->props[$prop] ?? null;

        return match (true) {
            $bound === null => null,
            $bound === 'today' => $this->days('now'),
            is_array($bound) => $this->days($values[$bound['field']] ?? null),
            default => [$bound, $bound],
        };
    }

    /**
     * The first and last day `value` (a day, a moment, or `'now'`) may be for the user. A day is itself; a moment falls on
     * one day in a known zone. With none, each user sees their own, which the server doesn't know: any day the moment
     * is somewhere on Earth, so a save never rejects what the user's picker offered.
     *
     * @return ?array{string, string} null when `value` is no date
     */
    private function days(mixed $value): ?array
    {
        if (Dates::isDay($value)) {
            return [$value, $value];
        }
        if ($value !== 'now' && ! Dates::isMoment($value)) {
            return null;
        }
        $moment = new DateTimeImmutable($value);
        $zone = $this->props['timezone'] ?? Backend::timezoneSetting();
        $in = fn (string $zone) => $moment->setTimezone(new DateTimeZone($zone))->format('Y-m-d');

        // `Etc/GMT+12` is UTC−12, the last zone to start a day; `Etc/GMT-14` is UTC+14, the first.
        return $zone === null ? [$in('Etc/GMT+12'), $in('Etc/GMT-14')] : [$in($zone), $in($zone)];
    }

    private function limitMessage(string $message, array $params = []): string
    {
        return Backend::translator()->translate($message, ['attribute' => $this->labelText(), ...$params]);
    }
}
