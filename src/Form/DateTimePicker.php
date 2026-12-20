<?php

namespace Kabinet\Form;

use Kabinet\Dates;

/** A moment (`Moment`): UTC in the protocol, the app's time zone in the database. */
class DateTimePicker extends Field
{
    use DateLimits;

    protected const EXPECTS = 'a date and time (ISO 8601 in UTC)';

    /** Shown and entered in this IANA zone for every user, over the panel's (`Backend::timezone`). */
    public function timezone(string $zone): static
    {
        return $this->prop('timezone', Dates::zone($zone));
    }

    public function present(mixed $value): mixed
    {
        return Dates::moment($value);
    }

    /** The moment as a model's column takes it: its wall time in the app's zone, as Eloquent and Doctrine write one. */
    public function store(?string $moment): ?string
    {
        return $moment === null ? null : Dates::stored($moment);
    }

    /** A date cell, or text a person writes in the app's zone (`2026-12-07 10:15`); anything else is left for validation. */
    public function fromCell(mixed $cell): mixed
    {
        $value = parent::fromCell($cell);

        return $value === null ? null : Dates::moment($value);
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return Dates::isMoment($value);
    }
}
