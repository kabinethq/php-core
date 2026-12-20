<?php

namespace Kabinet\Form;

use Closure;
use Kabinet\Backend;
use Kabinet\Dependencies;
use Kabinet\JsonKey;
use Kabinet\Key;
use Kabinet\Ports\Files;
use Kabinet\Validation\Rule;
use Kabinet\Validation\ValidationError;
use Kabinet\Validation\Validator;
use LogicException;

/** An ordered list of fields that renders a schema, validates input, reads and writes records. */
final class Form
{
    /**
     * @param  list<Field>  $fields
     * @param  list<Field>  $all  every field, those the user can't see too: a sync rule reads their values
     * @param  list<string>  $readonly  keys of the fields the user sees but can't change
     * @param  array<string, mixed>  $defaults  what a create stores for fields the user can't write
     * @param  array<string, mixed>  $shownDefaults  the user's defaults of the fields they write, which the schema shows
     */
    private function __construct(
        private readonly array $fields,
        private readonly array $all,
        private readonly array $readonly = [],
        private readonly array $defaults = [],
        private readonly array $shownDefaults = [],
    ) {}

    /** @var list<Closure(array, ?object): array> checks over several fields (`rule`), in order */
    private array $rules = [];

    /** @var (Closure(object): list<Field>)|null the fields a saved record adds (`forRecord`) */
    private ?Closure $recordFields = null;

    /** @param list<Field> $fields */
    public static function make(array $fields): self
    {
        return new self($fields, $fields);
    }

    /**
     * A check over several fields, once each field passed its own: `rule` gets the values the record will hold
     * after the write (the record's, with the checked input on top; a new record's: the input, the defaults and,
     * made through a relation, its keys) and the record (null on create and in an action without one). It returns messages by field key, one or a
     * list each (`:attribute` reads the field's label); none: valid. Every rule runs, in order, and their messages
     * make one 422:
     * `->rule(fn (array $values, ?Item $item) => $values['parent_id'] === $values['id'] ? ['parent_id' => 'Not itself.'] : [])`.
     *
     * @param  Closure(array<string, mixed>, ?object): array<string, string|list<string>>  $rule
     */
    public function rule(Closure $rule): self
    {
        $this->rules[] = $rule;

        return $this;
    }

    /**
     * This form with `fields` after its own, its rules kept: what modules add (`Kabinet::extend`).
     *
     * @param  list<Field>  $fields
     */
    public function with(array $fields): self
    {
        $form = self::make([...$this->fields, ...$fields]);
        $form->rules = $this->rules;
        $form->recordFields = $this->recordFields;

        return $form;
    }

    /**
     * Fields that depend on the saved record, such as one image per size its slider shows:
     * `->forRecord(fn (Slide $slide) => array_map(fn (string $size) => ImageUpload::make("images->{$size}"), $slide->slider->sizes))`.
     * They go after the form's own, or in place of the one with the same key. A new record has none: it is saved
     * first. Lists and bulk actions know only the form's own fields.
     *
     * @param  Closure(object): list<Field>  $fields  takes the record; it runs on every read and write of one, deletes too
     */
    public function forRecord(Closure $fields): self
    {
        $this->recordFields = $fields;

        return $this;
    }

    /** Whether a saved record may have fields of its own (`forRecord`). */
    public function variesByRecord(): bool
    {
        return $this->recordFields !== null;
    }

    /** The form of the saved `record`, with its own fields (`forRecord`). */
    public function of(object $record): self
    {
        if ($this->recordFields === null) {
            return $this;
        }
        $fields = [];
        foreach ([...$this->fields, ...($this->recordFields)($record)] as $field) {
            $fields[$field->key] = $field;
        }
        $form = self::make(array_values($fields));
        $form->rules = $this->rules;
        $where = 'A '.$record::class." record's form";
        foreach ($form->fields as $field) {
            // Their options come from an endpoint of the resource's form, which knows no record.
            if (! in_array($field, $this->fields, true) && ($field instanceof RelationshipSelect || $field instanceof MorphToSelect)) {
                throw new LogicException("{$where} field `{$field->key}`: `forRecord` takes no related records to pick; use a `Select` with options.");
            }
        }
        $form->validateDependencies($where);

        return $form;
    }

    /** The fields `user` may see, and which of them they may change: the form as they get it, read it and write it. */
    public function for(object $user): self
    {
        $fields = array_values(array_filter($this->fields, fn (Field $field) => $field->isVisibleTo($user)));
        $readonly = array_filter($fields, fn (Field $field) => $field->isReadonlyFor($user));

        $defaults = [];
        $shown = [];
        foreach ($this->fields as $field) {
            if ($field->hasDefault() && (! $field->isVisibleTo($user) || $field->isReadonlyFor($user))) {
                $defaults[$field->key] = $field->defaultValue($user);
            } elseif ($field->defaultsByUser()) {
                $shown[$field->key] = $field->defaultValue($user);
            }
        }

        $form = new self($fields, $this->all, array_values(array_map(fn (Field $field) => $field->key, $readonly)), $defaults, $shown);
        $form->rules = $this->rules;

        return $form;
    }

    public function schema(string $resource): array
    {
        return array_map(function (Field $field) use ($resource) {
            $schema = $field->schema($resource);
            if (($this->shownDefaults[$field->key] ?? null) !== null) {
                $schema['props']['default'] = $this->shownDefaults[$field->key];
            }
            if ($this->isReadonly($field)) {
                $schema['props']['editable'] = false;
            }
            if (($hint = $field->hintOf()) !== null) {
                $schema['props']['hint'] = $hint;
            }

            return $schema;
        }, $this->fields);
    }

    /** @return list<Field> */
    public function fields(): array
    {
        return $this->fields;
    }

    /** The relationship field `key`, whose options the client may fetch. */
    public function relationship(string $key): ?RelationshipSelect
    {
        $field = $this->field($key);

        return $field instanceof RelationshipSelect ? $field : null;
    }

    /**
     * `record`'s links as its many-to-many fields (`RelationshipSelect::multiple`) show them: the keys of the
     * linked records `user` may see, by field. They are no column, so no `values` has them.
     *
     * @return array<string, list<string>>
     */
    public function links(object $record, object $user): array
    {
        $links = [];
        foreach ($this->multiples() as $field) {
            $links[$field->key] = $field->getRelationship()->linked($record, $user);
        }

        return $links;
    }

    /**
     * Splits what a write checked (`toCreate`, `toUpdate`) into the columns it stores and the links of its
     * many-to-many fields, which only a saved record can have (`link`).
     *
     * @return array{array<string, mixed>, array<string, list<string>>}
     */
    public function withoutLinks(array $values): array
    {
        $keys = [...array_map(fn (Field $field) => $field->key, $this->multiples()), ...array_keys(self::related($this->fields))];
        $links = array_intersect_key($values, array_flip($keys));

        return [array_diff_key($values, $links), $links];
    }

    /**
     * Syncs saved `record`'s many-to-many fields to `links` (`withoutLinks`), and writes its `relation.column`
     * fields into its to-one related record, made when it has none.
     */
    public function link(object $record, array $links, object $user): void
    {
        $related = self::related($this->fields);
        $columns = [];
        foreach ($links as $key => $value) {
            if (isset($related[$key])) {
                [$relation, $column] = $related[$key];
                $columns[$relation][$column] = $value;
            } else {
                $this->relationship($key)->getRelationship()->sync($record, $value, $user);
            }
        }
        foreach ($columns as $relation => $values) {
            $one = Backend::relations()->one($record, $relation);
            Backend::records()->fill($one, $values);
            Backend::records()->save($one);
        }
    }

    /**
     * The `relation.column` fields: a column of the record's to-one related record (`Relations::ownsOne`).
     *
     * @param  list<Field>  $fields
     * @return array<string, array{string, string}> key => [relation, column]
     */
    private static function related(array $fields): array
    {
        $related = [];
        foreach ($fields as $field) {
            if (str_contains($field->key, '.')) {
                $related[$field->key] = explode('.', $field->key, 2);
            }
        }

        return $related;
    }

    /** `record`'s values of its `relation.column` fields; a related record not made yet reads as empty. */
    public function relatedValues(object $record): array
    {
        return self::relatedOf($record, $this->fields);
    }

    /** `record`'s values of its fields that read them by `Field::value`. */
    public function valuesBy(object $record): array
    {
        return self::valuesByOf($record, $this->fields);
    }

    /** @param  list<Field>  $fields */
    private static function valuesByOf(object $record, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $values += $field->valueOf($record);
        }

        return $values;
    }

    /** @param  list<Field>  $fields */
    private static function relatedOf(object $record, array $fields): array
    {
        $values = [];
        foreach (self::related($fields) as $key => [$relation, $column]) {
            $values[$key] = Backend::records()->values(Backend::relations()->one($record, $relation))[$column] ?? null;
        }

        return $values;
    }

    /** Each `relation.column` field names a to-one relation `model` owns (has-one, morph-one), one level deep. */
    public function validateRelated(string $where, string $model): void
    {
        foreach (self::related($this->fields) as $key => [$relation, $column]) {
            if (str_contains($column, '.') || ! Backend::relations()->ownsOne($model, $relation)) {
                throw new LogicException("{$where} field `{$key}`: `{$relation}` must be a has-one or morph-one relation of the model, one level deep.");
            }
        }
    }

    /** @return list<RelationshipSelect> */
    private function multiples(): array
    {
        return array_values(array_filter($this->fields, fn (Field $field) => $field instanceof RelationshipSelect && $field->isMultiple()));
    }

    /** The file field `key`, whose files the client may upload and fetch. */
    public function file(string $key): ?FileUpload
    {
        $field = $this->field($key);

        return $field instanceof FileUpload ? $field : null;
    }

    /** The field `key`, if the form has it. */
    public function field(string $key): ?Field
    {
        foreach ($this->fields as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /**
     * `record`'s files to delete with it: each one's disk and path there. Not its to-one related record's
     * (`info.cover`): that record may outlive it, and its column would then name a file that's gone. Nor a field's
     * that `keepFiles`.
     *
     * @return list<array{Files, string}>
     */
    public function files(object $record): array
    {
        $files = [];
        foreach ($this->fields as $field) {
            $path = $field instanceof FileUpload && ! str_contains($field->key, '.') && ! $field->keepsFiles() ? $field->pathOf($record) : null;
            if ($path !== null) {
                $files[] = [$field->files($record), $path];
            }
        }

        return $files;
    }

    /**
     * The startup check: `depends_on` and `visible_when` name fields of this form, with no cycle.
     * `where` names the form in the message, such as "Resource `orders` form".
     */
    public function validateDependencies(string $where): void
    {
        $graph = [];
        $keys = array_map(fn (Field $field) => $field->key, $this->fields);
        foreach ($this->fields as $field) {
            $field->validate($where);
            $graph[$field->key] = $field->reads();
            foreach (array_diff($field->uniqueWhere(), $keys) as $unknown) {
                throw new LogicException("{$where} field `{$field->key}`: no field `{$unknown}` for `unique`'s `where`.");
            }
            foreach (array_diff($field->limitFields(), $keys) as $unknown) {
                throw new LogicException("{$where} field `{$field->key}`: no field `{$unknown}` to bound its dates.");
            }
        }
        Dependencies::validate($graph, $where, 'field');
        $this->validateSync($where);
    }

    /** A sync rule's `sync_on`: other fields of this form, at least one. Unlike `depends_on` a cycle is fine: states never cascade. */
    private function validateSync(string $where): void
    {
        $keys = array_map(fn (Field $field) => $field->key, $this->fields);
        foreach (array_filter($this->fields, fn (Field $field) => $field->hasSync()) as $field) {
            $fail = fn (string $why) => throw new LogicException("{$where} field `{$field->key}`: {$why}.");
            $field->syncOn() === [] && $fail('`sync_on` names no field');
            in_array($field->key, $field->syncOn(), true) && $fail('`sync_on` names the field itself');
            foreach (array_diff($field->syncOn(), $keys) as $unknown) {
                $fail("no field `{$unknown}` to sync on");
            }
        }
    }

    /**
     * The state of every field with a sync rule (`Field::sync`) for the form's values: the record with
     * the writable fields of `input` on top (a new record: the defaults instead). The field's own
     * `readonly` (from the user's rights) and `required` hold too; `value` only with the rule's own `readonly`.
     *
     * @return array<string, array{readonly: bool, required: bool, value?: mixed}>
     */
    public function states(array $input, object $record, object $user): array
    {
        return $this->statesOf($this->fields, $this->settable($input, ! Backend::records()->exists($record)), $this->storedOf($record), $user);
    }

    /** `states` for a custom source's record, by its values (`Finds::values`); null: a new record. */
    public function statesFor(array $input, ?array $current, object $user): array
    {
        return $this->statesOf($this->fields, $this->settable($input, $current === null), $current === null ? $this->defaults : self::presentValues($current, $this->all), $user);
    }

    /** `input` less the create-only fields on an update: they are never saved there, so no rule may read them. */
    private function settable(array $input, bool $creating): array
    {
        $createOnly = array_filter($this->all, fn (Field $field) => $field->isCreateOnly());

        return $creating ? $input : array_diff_key($input, array_flip(array_map(fn (Field $field) => $field->key, $createOnly)));
    }

    /** What a sync rule reads as the record's: its values as the client gets them, the defaults for a new one. */
    private function storedOf(object $record): array
    {
        return Backend::records()->exists($record) ? self::present($record, $this->all) : $this->defaults;
    }

    /**
     * `states` of `fields`. A save takes every field's, those hidden from the user too: a rule's
     * `value` is the server's, and a save by someone who can't see the field mustn't leave the
     * record outside the rule.
     *
     * @param  list<Field>  $fields
     * @return array<string, array{readonly: bool, required: bool, value?: mixed}>
     */
    private function statesOf(array $fields, array $input, array $stored, object $user): array
    {
        $values = [...$stored, ...$this->writableIn($input)];

        $states = [];
        foreach (array_filter($fields, fn (Field $field) => $field->hasSync()) as $field) {
            $states[$field->key] = $this->state($field, $field->synced($values, $user));
        }

        return $states;
    }

    /** @return array{readonly: bool, required: bool, value?: mixed} */
    private function state(Field $field, array $rule): array
    {
        $state = [
            'readonly' => $this->isReadonly($field) || ($rule['readonly'] ?? false) === true,
            'required' => $field->isRequired() || ($rule['required'] ?? false) === true,
        ];
        if (($rule['readonly'] ?? false) === true && array_key_exists('value', $rule)) {
            $state['value'] = $rule['value'];
        }

        return $state;
    }

    /**
     * Checks `input` as a create (a new `record`) or an update would, and returns what to write.
     *
     * A create checks every field, so `required` catches missing ones. An update is partial: it
     * checks the fields present in `input`, and those that read one of them (`depends_on`,
     * `visible_when`), against the record with the changes applied. A field `visible_when` hides
     * isn't checked or written, unless its `whenHidden` says what to write. `user` is whose input it is: a relationship field
     * accepts only what they may see.
     *
     * Sync rules (`states`) come first. A field they make read-only ignores its input and stores the
     * rule's `value`, if it gives one, even a field the user can't see or write. One they make required is checked as a field that reads its
     * `sync_on` would be: an update that changes none of them leaves it alone.
     *
     * @throws ValidationError
     */
    public function validate(array $input, object $record, object $user): array
    {
        return $this->checked($input, $this->storedOf($record), self::present($record, $this->all), ! Backend::records()->exists($record), $record, $user);
    }

    /**
     * `validate` for a custom source's record (`Source\Writes`): `current` is its values (`Finds::values`),
     * null for a new one. With no model to ask, no column is required or unique by itself: `required` says so.
     *
     * @throws ValidationError
     */
    public function validateValues(array $input, ?array $current, object $user): array
    {
        $stored = $current === null ? $this->defaults : self::presentValues($current, $this->all);

        return $this->checked($input, $stored, $stored, $current === null, null, $user);
    }

    /**
     * `validate`'s checks. `stored`: the record's values a sync rule reads (`statesOf`); `present`: those the
     * checks read under the changes; `record`: the model, or null for a custom source's record.
     */
    private function checked(array $input, array $stored, array $present, bool $creating, ?object $record, object $user): array
    {
        $input = $this->settable($input, $creating);
        $states = $this->statesOf($this->all, $input, $stored, $user);
        $held = array_filter($states, fn (array $state) => $state['readonly']);
        $required = array_keys(array_filter($states, fn (array $state) => $state['required']));
        $input = array_diff_key($input, $held);

        $changes = $this->writableIn($input);
        // Every field's, hidden ones too, as `statesOf` reads them: a parent the user can't see still decides
        // what shows and what may be picked. Only the checks read these; what's written is `changes`.
        $values = [...$present, ...$changes];
        $shown = array_filter($this->writable(), fn (Field $field) => $field->isShownFor($values));
        $checked = array_filter($shown, fn (Field $field) => ! isset($held[$field->key]) && ($creating || array_key_exists($field->key, $changes)
            || array_intersect([...$field->reads(), ...$field->syncOn(), ...$field->uniqueWhere(), ...$field->limitFields()], array_keys($changes)) !== []));
        // One checked only because it reads a change holds its stored value as the client sees it, not input.
        $reread = $creating ? [] : array_values(array_diff(array_map(fn (Field $field) => $field->key, $checked), array_keys($changes)));
        // A create checks what came, as before: a field the model fills itself isn't required of the user.
        self::check($checked, $creating ? $input : $values, $values, $record, $user, $required, $reread, $creating);

        // A hidden field takes no part: its input is never written (it wasn't checked) and what it holds stays,
        // unless its `whenHidden` says what to write.
        $hidden = array_filter($this->writable(), fn (Field $field) => ! in_array($field, $shown, true));
        $ruled = array_map(fn (array $state) => $state['value'], array_filter($held, fn (array $state) => array_key_exists('value', $state)));
        $cleared = array_merge([], ...array_map(fn (Field $field) => $field->hiddenValue($creating ? null : $record), array_values($hidden)));
        $written = [...array_diff_key($changes, array_flip(array_map(fn (Field $field) => $field->key, $hidden))), ...$cleared, ...$ruled];
        $this->checkRules([...$present, ...$written], $creating ? null : $record);

        return $written;
    }

    /**
     * An action's `values`, checked as a create checks a record: the writable fields' values only,
     * so a handler never sees a value the form doesn't declare (mass-assignment guard) or one the
     * user may not write. A field `visible_when` hides is neither checked nor passed on. `record`: the one a
     * record action runs on, for the form's own rules (`rule`).
     *
     * @throws ValidationError
     */
    public function accept(array $values, object $user, ?object $record = null): array
    {
        $values = $this->writableIn($values);
        $shown = array_values(array_filter($this->writable(), fn (Field $field) => $field->isShownFor($values)));
        self::check($shown, $values, $values, null, $user);
        $accepted = array_intersect_key($values, array_flip(array_map(fn (Field $field) => $field->key, $shown)));
        $this->checkRules($accepted, $record);

        return $accepted;
    }

    /**
     * The form's own rules (`rule`) over `values`, once every field passed: their messages by field key.
     *
     * @throws ValidationError
     */
    private function checkRules(array $values, ?object $record): void
    {
        $errors = [];
        foreach ($this->rules as $rule) {
            foreach ($rule($values, $record) as $key => $messages) {
                foreach ((array) $messages as $message) {
                    $errors[$key][] = Backend::translator()->translate($message, ['attribute' => $this->field($key)?->labelText() ?? $key]);
                }
            }
        }
        if ($errors) {
            throw new ValidationError($errors);
        }
    }

    /**
     * Checks `data` against `fields`: every field, as a create does. `record` is the model the
     * fields edit, or null for fields that belong to no column, such as an action's form. `values`
     * are the form's values, which dependent fields' options are computed from. `required`: keys of
     * fields a sync rule makes required. `reread`: keys of fields whose value is the stored one, not
     * the user's: only whether they're required and still an option is theirs to answer for.
     *
     * @param  list<Field>  $fields
     * @param  list<string>  $required
     * @param  list<string>  $reread
     *
     * @throws ValidationError
     */
    private static function check(array $fields, array $data, array $values, ?object $record, object $user, array $required = [], array $reread = [], bool $creating = true): void
    {
        $records = Backend::records();
        // A field of no column (an action's) may be left empty: `required` is what asks for a value.
        $nullable = $record ? $records->nullable($record) : array_fill_keys(array_map(fn (Field $field) => $field->key, $fields), true);
        // A key inside a JSON column (`options->sip`) holds null as JSON does; a related record's column is its model's.
        foreach ($fields as $field) {
            (str_contains($field->key, '->') || str_contains($field->key, '.')) && $nullable[$field->key] = true;
        }
        $own = fn (Field $field) => ! in_array($field->key, $reread, true);

        $rules = [];
        $labels = [];
        foreach ($fields as $field) {
            // Presets and model defaults are already set on a new record; any other NOT NULL column must come from
            // input. A key that is no column (a model's accessor, such as a user's roles) is the model's to handle.
            $requiredByModel = $record && $creating && ($nullable[$field->key] ?? true) === false && ! $records->has($record, $field->key);
            $alsoRequired = $requiredByModel || in_array($field->key, $required, true);
            $rules[$field->key] = $own($field) ? $field->rules($record, $alsoRequired, $user)
                : ($field->isRequired() || $alsoRequired ? [Rule::required()] : []);
            $labels[$field->key] = $field->labelText();
        }
        $errors = Validator::errors($data, $rules, $labels, $nullable);

        // Types are checked after every rule, and only for fields whose rules passed, as in Rust:
        // so a field shows one message, and type messages come after rule messages.
        foreach ($fields as $field) {
            if (isset($errors[$field->key]) || ! array_key_exists($field->key, $data)) {
                continue;
            }
            // A stored value checked again only for its limits: a bound it reads may have moved.
            $type = $own($field) ? $field->typeError($data[$field->key], $record, $nullable[$field->key] ?? false) : null;
            $message = $type ?? $field->limitError($data[$field->key], $values);
            if ($message !== null) {
                $errors[$field->key] = [$message];
            }
        }

        // Unique among the rows sharing other fields' values: only once the value and those fields are valid.
        foreach ($fields as $field) {
            $value = $data[$field->key] ?? null;
            if ($field->uniqueWhere() === [] || isset($errors[$field->key]) || $value === null || $value === ''
                || array_intersect($field->uniqueWhere(), array_keys($errors)) !== []) {
                continue;
            }
            $message = $field->takenError($value, $values, $record);
            if ($message !== null) {
                $errors[$field->key] = [$message];
            }
        }

        // A repeater's rows only once the list itself is valid: a broken list is one error, not one per row.
        foreach ($fields as $field) {
            if ($field instanceof Repeater && $own($field) && ! isset($errors[$field->key]) && is_array($data[$field->key] ?? null)) {
                $errors += $field->rowErrors($data[$field->key], $user);
            }
        }

        // Dependencies last: a value is matched against its parents' only when it and they are valid.
        foreach ($fields as $field) {
            $value = $data[$field->key] ?? null;
            if (isset($errors[$field->key]) || $value === null || $value === '' || $field->dependencies() === []
                || array_intersect($field->dependencies(), array_keys($errors)) !== []) {
                continue;
            }
            if (! $field->isOptionFor($value, Dependencies::of($values, $field->dependencies()), $record, $user)) {
                $errors[$field->key] = [Backend::translator()->translate('The selected :attribute is invalid.', ['attribute' => $field->labelText()])];
            }
        }

        if ($errors) {
            throw new ValidationError($errors);
        }
    }

    /**
     * The record's key and its values for this form's fields only, as the client gets them.
     * Reads through `Records::values`, so the model's hidden columns never leak.
     */
    public function read(object $record): array
    {
        return [Backend::records()->keyName($record) => Key::of($record), ...$this->values($record)];
    }

    /** The record's values for this form's fields, as the client gets them, without its key. */
    public function values(object $record): array
    {
        return self::present($record, $this->fields);
    }

    /** `values` from a record's values as its source reads them (`Finds::values`). */
    public function valuesOf(array $attributes): array
    {
        return self::presentValues($attributes, $this->fields);
    }

    /**
     * The model's values for `fields`, as the client gets them.
     *
     * @param  list<Field>  $fields
     */
    private static function present(object $record, array $fields): array
    {
        return self::presentValues([...Backend::records()->values($record), ...self::relatedOf($record, $fields), ...self::valuesByOf($record, $fields)], $fields);
    }

    /** @param  list<Field>  $fields */
    private static function presentValues(array $attributes, array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            if (JsonKey::is($field->key)) {
                $attributes[$field->key] = JsonKey::read($attributes, $field->key);
            }
            $values += $field->presentFrom($attributes);
        }

        return $values;
    }

    /**
     * What a create from `input` writes (`Source\Writes::create`): the defaults of the fields the user
     * can't write, then the checked input as the columns store it. Keys that aren't writable form fields
     * are ignored (mass-assignment guard). `record`: a model's new record, which may already hold
     * server-owned columns (presets); null for a custom source. `joined`: the keys of the relation it is made
     * through (`Relations::joining`), which the rules see and which win over the input.
     *
     * @throws ValidationError
     */
    public function toCreate(array $input, ?object $record, object $user, array $joined = []): array
    {
        $fixed = [...$this->defaults, ...$joined];
        if ($record === null) {
            $valid = $this->checked($input, $fixed, $fixed, true, null, $user);
        } else {
            // Set first, as presets are: validation then doesn't ask the user for what they can't write.
            Backend::records()->fill($record, $fixed);
            $valid = $this->checked($input, $this->storedOf($record), [...self::present($record, $this->all), ...$joined], true, $record, $user);
        }

        // The relation's own attributes win over the form's: a new order of this customer is this customer's.
        return [...$this->defaults, ...$this->stored($valid, $record), ...$joined];
    }

    /**
     * What an update from `input` writes (`Source\Writes::update`): the writable fields present in it,
     * checked, as the columns store them. `record`: the model, or a custom source's record's values.
     *
     * @throws ValidationError
     */
    public function toUpdate(array $input, object|array $record, object $user): array
    {
        return is_array($record)
            ? $this->stored($this->validateValues($input, $record, $user), null)
            : $this->stored($this->validate($input, $record, $user), $record);
    }

    /**
     * Valid `values` as the columns store them: a file field's upload becomes its path (`FileUpload::store`),
     * a repeater's rows keep their declared keys only (`Repeater::store`), a checkbox list's ticks go in
     * the options' order (`CheckboxList::store`), a moment goes in the app's time zone
     * (`DateTimePicker::store`), and a null or blank password or a `virtual` field isn't written at all.
     */
    private function stored(array $values, ?object $record): array
    {
        foreach ($this->fields as $field) {
            if (! array_key_exists($field->key, $values)) {
                continue;
            }
            if ($field->isVirtual()) {
                unset($values[$field->key]);

                continue;
            }
            if ($field instanceof FileUpload) {
                $values[$field->key] = $field->store($values[$field->key], $record ?? throw new LogicException("Field `{$field->key}`: a file field needs a model resource."));
            }
            if ($field instanceof Repeater || $field instanceof CheckboxList || $field instanceof KeyValueInput) {
                $values[$field->key] = $field->store($values[$field->key]);
            }
            // A custom source gets the protocol's moment: only a model's column is in the app's zone.
            if ($field instanceof DateTimePicker && $record !== null) {
                $values[$field->key] = $field->store($values[$field->key]);
            }
            // The form never shows the stored one, so an untouched password field comes back empty.
            if ($field instanceof Password && ($values[$field->key] ?? '') === '') {
                unset($values[$field->key]);
            }
        }
        $columns = [];
        foreach ($values as $key => $value) {
            $columns += ($this->field($key)?->columns($value) ?? [$key => $value]);
        }

        return $columns;
    }

    private function isReadonly(Field $field): bool
    {
        return in_array($field->key, $this->readonly, true);
    }

    /**
     * The fields the user may change. A read-only one is left out of writes as if it weren't in the
     * form: the client sends whatever its control holds, and that isn't the user's mistake.
     *
     * @return list<Field>
     */
    private function writable(): array
    {
        return array_values(array_filter($this->fields, fn (Field $field) => ! $this->isReadonly($field)));
    }

    /** The values in `input` for writable fields only, as each writes them. */
    private function writableIn(array $input): array
    {
        $written = [];
        foreach ($this->writable() as $field) {
            if (array_key_exists($field->key, $input)) {
                $written[$field->key] = $field->written($input[$field->key]);
            }
        }

        return $written;
    }
}
