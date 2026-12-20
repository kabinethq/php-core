<?php

namespace Kabinet\Form;

use Kabinet\Validation\Rule;
use Kabinet\Validation\Validator;
use LogicException;

/**
 * A list of rows kept in one JSON column, each row edited by the repeater's own fields (`fields`).
 * The client always gets a list, `[]` for a NULL column; a row has every declared key, in order.
 */
class Repeater extends Field
{
    public const NOT_ROWS = 'The :attribute field must be a list of rows.';

    /** @var list<Field> */
    private array $fields = [];

    /**
     * A row's fields: TextInput, MarkdownEditor, NumberInput, DatePicker, DateTimePicker, Select or Toggle, with no behaviour of
     * their own (visibility, sync, dependencies, a default): a row is checked as a whole create.
     *
     * @param  list<Field>  $fields
     */
    public function fields(array $fields): static
    {
        $this->fields = $fields;

        return $this;
    }

    /** @return list<Field> */
    public function rowFields(): array
    {
        return $this->fields;
    }

    /** A row's fields on one line, like a table's, their labels once above the rows; stacked again on a narrow screen. */
    public function inline(bool $inline = true): static
    {
        unset($this->props['inline']);

        return $inline ? $this->prop('inline', true) : $this;
    }

    public function minItems(int $min): static
    {
        $this->rules[] = Rule::of(fn (mixed $rows) => count($rows ?? []) >= $min ? null : 'The :attribute field must have at least :min items.', ['min' => $min]);

        return $this->prop('minItems', $min);
    }

    public function maxItems(int $max): static
    {
        $this->rules[] = Rule::of(fn (mixed $rows) => count($rows ?? []) <= $max ? null : 'The :attribute field must not have more than :max items.', ['max' => $max]);

        return $this->prop('maxItems', $max);
    }

    public function validate(string $where): void
    {
        $fail = fn (string $why) => throw new LogicException("{$where} field `{$this->key}`: {$why}.");
        $this->fields === [] && $fail('a repeater needs `fields`');
        foreach ($this->fields as $field) {
            $field instanceof TextInput || $field instanceof NumberInput || $field instanceof DatePicker
                || $field instanceof DateTimePicker || $field instanceof Select || $field instanceof Toggle
                || $fail("row field `{$field->key}` must be a TextInput, MarkdownEditor, RichEditor, NumberInput, DatePicker, DateTimePicker, Select or Toggle");
            // A picture goes to the field's own upload endpoint, which a row's field doesn't have.
            $field instanceof RichEditor && $field->attachmentField() !== null && $fail("row field `{$field->key}` can't take `attachments`");
            $field->isPlain() || $fail("row field `{$field->key}` can't be visible, readonly, unique, synced, have a default, depends_on or visible_when");
            $field->validate($where);
        }
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        $schema['props']['fields'] = array_map(fn (Field $field) => $field->schema($resource), $this->fields);

        return $schema;
    }

    /** "A list of rows" first: `required` and the item counts read a list. */
    public function rules(?object $record, bool $required, object $user): array
    {
        $rows = Rule::of(fn (mixed $value) => $value === null || self::isRows($value) ? null : self::NOT_ROWS);

        return [$rows, ...parent::rules($record, $required, $user)];
    }

    /**
     * Each row's errors, under `key.index.field`, for rows that passed the repeater's own rules: a
     * row field's rules, then its type, as on a create. A row field that isn't required takes null.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<string>>
     */
    public function rowErrors(array $rows, object $user): array
    {
        $rules = $labels = $nullable = [];
        foreach ($this->fields as $field) {
            $rules[$field->key] = $field->rules(null, false, $user);
            $labels[$field->key] = $field->labelText();
            $nullable[$field->key] = true;
        }

        $errors = [];
        foreach ($rows as $index => $row) {
            $rowErrors = Validator::errors($row, $rules, $labels, $nullable);
            foreach ($this->fields as $field) {
                $message = isset($rowErrors[$field->key]) || ! array_key_exists($field->key, $row) ? null : $field->typeError($row[$field->key], null, true) ?? $field->limitError($row[$field->key], $row);
                if ($message !== null) {
                    $rowErrors[$field->key] = [$message];
                }
            }
            foreach ($rowErrors as $key => $messages) {
                $errors["{$this->key}.{$index}.{$key}"] = $messages;
            }
        }

        return $errors;
    }

    /** Valid rows as the column keeps them: the declared keys only, in order. */
    public function store(?array $rows): array
    {
        return array_map($this->row(...), $rows ?? []);
    }

    public function present(mixed $value): mixed
    {
        $rows = is_string($value) ? json_decode($value, true) : $value;

        return is_array($rows) ? array_map($this->row(...), $rows) : [];
    }

    /** The cell's text as JSON; text that isn't JSON stays text, for "must be a list of rows". */
    public function fromCell(mixed $cell): mixed
    {
        $value = parent::fromCell($cell);
        if (! is_string($value)) {
            return $value;
        }
        $rows = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $rows : $value;
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        // The rules checked it.
        return true;
    }

    /** Every declared key of `row`, in order; a missing one is null. A rich editor's markup is cleaned, stored and read. */
    private function row(array $row): array
    {
        $values = [];
        foreach ($this->fields as $field) {
            $value = $row[$field->key] ?? null;
            $values[$field->key] = $field instanceof RichEditor ? $field->written($value) : $value;
        }

        return $values;
    }

    /**
     * A JSON list whose items are all JSON objects. A decoded object is an array too, told from a list
     * by its keys; `[]` reads as a list, so an empty row (`{}`) can't be told from one and is refused.
     */
    private static function isRows(mixed $value): bool
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return false;
        }
        foreach ($value as $row) {
            if (! is_array($row) || array_is_list($row)) {
                return false;
            }
        }

        return true;
    }
}
