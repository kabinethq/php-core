<?php

namespace Kabinet\Form;

/**
 * A new password, at least 8 characters. It never shows the stored one: a record's value is always null. Null or
 * blank keeps the password there is: the form doesn't write it (the model hashes what it gets).
 */
class Password extends Field
{
    /** What an update's `RecordChanged::after` holds for a password it set: that it changed, not to what. */
    public const CHANGED = '********';

    protected const EXPECTS = 'at least 8 characters';

    public function present(mixed $value): mixed
    {
        return null;
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return $value === null || $value === '' || (is_string($value) && mb_strlen($value) >= 8);
    }
}
