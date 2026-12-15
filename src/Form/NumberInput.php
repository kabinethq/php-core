<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Validation\Rule;

/** Integer or decimal number, as the model casts the column. */
class NumberInput extends Field
{
    protected const EXPECTS = 'a number';

    public function min(int|float $min): static
    {
        // `numeric` first: Rust's min_value rejects a non-number with "must be a number".
        array_push($this->rules, Rule::numeric(), Rule::min($min));

        return $this->prop('min', $min);
    }

    public function max(int|float $max): static
    {
        array_push($this->rules, Rule::numeric(), Rule::max($max));

        return $this->prop('max', $max);
    }

    /** A number stored as text (`"1"` in a JSON column, as Nova writes it) reaches the form as one. */
    public function present(mixed $value): mixed
    {
        return is_string($value) && is_numeric($value) ? $value + 0 : $value;
    }

    /** `"10"` is 10 and `"1.5"` is 1.5; `"cheap"` stays text, for "must be a number". */
    public function fromCell(mixed $cell): mixed
    {
        // A spreadsheet's number cell is already one.
        if (is_int($cell) || is_float($cell)) {
            return $cell;
        }

        return $this->present(parent::fromCell($cell));
    }

    /**
     * A JSON number of the column's type: `10.0` and `"10"` are not integers.
     *
     * ponytail: a field of no column (an action's) takes integers only, like the demo's; give it a
     * type when an action needs decimals.
     */
    protected function accepts(mixed $value, ?object $record): bool
    {
        $integer = $record === null || Backend::records()->isInteger($record, $this->key);

        return $integer ? is_int($value) : is_int($value) || is_float($value);
    }
}
