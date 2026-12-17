<?php

namespace Kabinet\Form;

/** A colour picked in the browser's own picker, kept as `#rrggbb` in lower case. */
class ColorInput extends Field
{
    protected const EXPECTS = 'a colour such as #1a2b3c';

    public function present(mixed $value): mixed
    {
        return is_string($value) ? strtolower($value) : $value;
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/D', $value) === 1;
    }
}
