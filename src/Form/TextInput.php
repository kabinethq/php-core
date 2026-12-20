<?php

namespace Kabinet\Form;

use Kabinet\Validation\Rule;

/** Text: one line, or several with `multiline`. */
class TextInput extends Field
{
    protected const EXPECTS = 'text';

    /** Edited in a textarea of `rows` lines, its line breaks kept: notes, or one address a line. */
    public function multiline(int $rows = 4): static
    {
        return $this->prop('rows', max(2, $rows));
    }

    /** Shows how many characters the value has (`props.show_count`), of how many with `maxLength`. */
    public function showCount(): static
    {
        return $this->prop('show_count', true);
    }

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
