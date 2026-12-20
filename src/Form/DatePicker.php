<?php

namespace Kabinet\Form;

use Kabinet\Dates;

/** A day without a time (`Day`): stored as `YYYY-MM-DD`, never shifted by a time zone. */
class DatePicker extends Field
{
    use DateLimits;

    protected const EXPECTS = 'a date (YYYY-MM-DD)';

    public function present(mixed $value): mixed
    {
        return Dates::day($value);
    }

    /** A date cell, or text a person writes (`2026-12-07`, `07.12.2026`); anything else is left for validation. */
    public function fromCell(mixed $cell): mixed
    {
        $value = parent::fromCell($cell);

        return $value === null ? null : Dates::read($value)?->format('Y-m-d') ?? $value;
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return Dates::isDay($value);
    }
}
