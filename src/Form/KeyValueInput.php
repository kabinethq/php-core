<?php

namespace Kabinet\Form;

/**
 * Pairs of a key and its text, such as replacements: a JSON object of strings, in the order entered.
 * Keys are distinct and not blank; an empty value is an empty string.
 */
class KeyValueInput extends Field
{
    protected const EXPECTS = 'pairs of a key and a text';

    /** The headings of the two columns, when not "Key" and "Value". */
    public function labels(string $key, string $value): static
    {
        return $this->prop('key_label', $key)->prop('value_label', $value);
    }

    /** Null, as a column nobody filled yet may hold, is no pairs. A JSON column the model doesn't cast comes as text. */
    public function present(mixed $value): mixed
    {
        $pairs = is_string($value) ? json_decode($value, true) : $value;

        return (object) (is_array($pairs) ? $this->store($pairs) : []);
    }

    /** Pairs as the column keeps them: text keys and values, a missing value an empty string. */
    public function store(?array $pairs): ?array
    {
        if ($pairs === null) {
            return null;
        }
        $stored = [];
        foreach ($pairs as $key => $value) {
            $stored[(string) $key] = (string) ($value ?? '');
        }

        return $stored;
    }

    /** The cell's text as JSON, as an export writes the pairs; text that isn't a JSON object stays text. */
    public function fromCell(mixed $cell): mixed
    {
        $value = parent::fromCell($cell);
        $pairs = is_string($value) ? json_decode($value, true) : null;

        return is_array($pairs) ? $pairs : $value;
    }

    /**
     * A JSON object of scalar or null values under keys not blank. Decoded, `{"0": "a"}` and `["a"]` are the same
     * array, so a list of texts passes as pairs keyed by number.
     */
    protected function accepts(mixed $value, ?object $record): bool
    {
        if (! is_array($value)) {
            return false;
        }
        foreach ($value as $key => $text) {
            if (trim((string) $key) === '' || ! (is_scalar($text) || $text === null) || is_bool($text)) {
                return false;
            }
        }

        return true;
    }
}
