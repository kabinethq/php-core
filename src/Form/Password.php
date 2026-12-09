<?php

namespace Kabinet\Form;

use Kabinet\Backend;

/**
 * A new password or another secret, at least 8 characters unless `minLength` says otherwise. It never shows the
 * stored one: a record's value is always null. Null or blank keeps the one there is: the form doesn't write it
 * (the model hashes or encrypts what it gets).
 */
class Password extends Field
{
    /** What an update's `RecordChanged::after` holds for a password it set: that it changed, not to what. */
    public const CHANGED = '********';

    private int $minLength = 8;

    /** The shortest it takes; 0 for any, such as a token of another service. */
    public function minLength(int $min): static
    {
        $this->minLength = max(0, $min);

        return $this->prop('minLength', $this->minLength);
    }

    /** Edited in a textarea, its line breaks kept: a PEM key, say. */
    public function multiline(): static
    {
        return $this->prop('multiline', true);
    }

    public function present(mixed $value): mixed
    {
        return null;
    }

    public function typeError(mixed $value, ?object $record, bool $nullable): ?string
    {
        if ($this->accepts($value, $record)) {
            return null;
        }

        return Backend::translator()->translate('The :attribute field must be at least :min characters.', [
            'attribute' => $this->labelText(),
            'min' => $this->minLength,
        ]);
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return $value === null || $value === '' || (is_string($value) && mb_strlen($value) >= $this->minLength);
    }
}
