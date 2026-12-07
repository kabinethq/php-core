<?php

namespace Kabinet\Form;

use Kabinet\Validation\Rule;

/** Single-line text. */
class TextInput extends Field
{
    protected const EXPECTS = 'text';

    public function minLength(int $min): static
    {
        array_push($this->rules, Rule::string(), Rule::minLength($min));

        return $this->prop('minLength', $min);
    }

    public function maxLength(int $max): static
    {
        // `string` first: Rust's max_length rejects a non-string with "must be a string".
        array_push($this->rules, Rule::string(), Rule::maxLength($max));

        return $this->prop('maxLength', $max);
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return is_string($value);
    }
}
