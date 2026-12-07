<?php

namespace Kabinet\Infolist;

use Kabinet\Dates;

/** A day, or with `time()` a moment the client shows in the user's time zone. */
class DateEntry extends Entry
{
    public function time(): static
    {
        $this->props['time'] = true;

        return $this;
    }

    /** A moment shown in this IANA zone for every user, over the panel's (`Backend::timezone`). */
    public function timezone(string $zone): static
    {
        $this->time()->props['timezone'] = Dates::zone($zone);

        return $this;
    }

    public function present(mixed $value): mixed
    {
        return isset($this->props['time']) ? Dates::moment($value) : Dates::day($value);
    }
}
