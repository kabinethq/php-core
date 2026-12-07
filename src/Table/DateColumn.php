<?php

namespace Kabinet\Table;

use Kabinet\Dates;

/** A day, or with `time()` a moment the client shows in the user's time zone. */
class DateColumn extends Column
{
    public function time(): static
    {
        return $this->prop('time', true);
    }

    /** A moment shown in this IANA zone for every user, over the panel's (`Backend::timezone`). */
    public function timezone(string $zone): static
    {
        return $this->time()->prop('timezone', Dates::zone($zone));
    }

    public function present(mixed $value): mixed
    {
        return isset($this->props['time']) ? Dates::moment($value) : Dates::day($value);
    }
}
