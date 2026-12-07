<?php

namespace Kabinet\Form;

/** On/off switch. */
class Toggle extends Field
{
    protected const EXPECTS = 'true or false';

    /** `true` / `false`, as an export writes them, or `1` / `0`; anything else stays as it is, for "must be true or false". */
    public function fromCell(mixed $cell): mixed
    {
        if (is_bool($cell)) {
            return $cell;
        }
        $value = parent::fromCell($cell);

        return match (is_string($value) ? strtolower($value) : $value) {
            'true', '1' => true,
            'false', '0' => false,
            default => $value,
        };
    }

    /** Only JSON booleans, not 1, "0" or "1". */
    protected function accepts(mixed $value, ?object $record): bool
    {
        return is_bool($value);
    }
}
