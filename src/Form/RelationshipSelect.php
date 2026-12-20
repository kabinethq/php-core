<?php

namespace Kabinet\Form;

use Closure;
use Kabinet\Backend;
use Kabinet\Relationship;
use LogicException;

/**
 * A foreign key, picked from the related records the user may see; options come from the options endpoint.
 * Or, `multiple`, the records a many-to-many relationship links: their keys, synced once the record is saved.
 */
class RelationshipSelect extends Field
{
    protected const EXPECTS = 'one of the options';

    private Relationship $relationship;

    private bool $multiple = false;

    /** `relationship`: the model's belongs-to relationship; `title`: the related column people know a record by. */
    public function relationship(string $relationship, string $title): static
    {
        $this->relationship = new Relationship($relationship, $title);

        return $this;
    }

    /**
     * Narrows the options, and what a save accepts, past the related model's policy: `scope` gets the user and the
     * related query and returns it (`Relationship::scope`). Call it after `relationship`.
     *
     * @param  Closure(object, object): object  $scope
     */
    public function scope(Closure $scope): static
    {
        $this->relationship->scope($scope);

        return $this;
    }

    /**
     * Picks a record of `resource` by its value `title`, the field's key holding its key: for any
     * source that finds records by key (`Source\Finds`), as the user sees them there (`Relationship::to`).
     *
     * @param  class-string<\Kabinet\Resource>  $resource
     */
    public function to(string $resource, string $title): static
    {
        $this->relationship = Relationship::to($resource, $title);

        return $this;
    }

    /**
     * Picks several records of the model's many-to-many relationship (`relationship`): the value is their
     * keys, written by linking and unlinking once the record is saved, never into a column. Records the
     * user can't see are neither shown nor unlinked.
     */
    public function multiple(): static
    {
        $this->multiple = true;

        return $this->prop('multiple', true);
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function getRelationship(): Relationship
    {
        return $this->relationship;
    }

    public function picker(?string $type): ?Relationship
    {
        return $type === null ? $this->relationship : null;
    }

    public function validate(string $where): void
    {
        $this->relationship->validate("{$where} field `{$this->key}`");
        if ($this->relationship->isReference() && $this->relationship->hasScope()) {
            throw new LogicException("{$where} field `{$this->key}`: `scope` narrows a model's `relationship`; `to` picks as the resource lists.");
        }
        if ($this->multiple && $this->relationship->isReference()) {
            throw new LogicException("{$where} field `{$this->key}`: `multiple` takes a model's many-to-many `relationship`, not `to`.");
        }
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        $schema['props']['optionsUrl'] = Relationship::optionsUrl($resource, $this->key);

        return $schema;
    }

    public function rules(?object $record, bool $required, object $user): array
    {
        $rule = $this->multiple ? $this->relationship->everyRule($this->model($record), $user) : $this->relationship->rule($this->model($record), $user);

        return [...parent::rules($record, $required, $user), $rule];
    }

    /** The same options as the options endpoint gives for these parents' values. */
    public function isOptionFor(mixed $value, array $depends, ?object $record, object $user): bool
    {
        return $this->relationship->find($this->model($record), $user, $value, $this->byColumn($depends)) !== null;
    }

    /** The model the relationship hangs off; a reference (`to`) needs none. */
    private function model(?object $record): string
    {
        return $this->relationship->isReference() ? '' : ($record ?? self::noRecord($this->key))::class;
    }

    /** `multiple`: the cell's text as a JSON list, as multipart sends it; other text stays text, for "must be a list". */
    public function fromCell(mixed $cell): mixed
    {
        $value = parent::fromCell($cell);
        $keys = $this->multiple && is_string($value) ? json_decode($value, true) : null;

        return is_array($keys) ? $keys : $value;
    }

    /** A foreign key travels as a key: a string, whatever the column holds. */
    public function present(mixed $value): mixed
    {
        if ($this->multiple) {
            return array_values(array_map('strval', $value ?? []));
        }

        return $value === null ? null : (string) $value;
    }

    /** ponytail: needs the model the relationship hangs off; an action's form has none, so no relationship fields there yet. */
    private static function noRecord(string $key): never
    {
        throw new LogicException("Field `{$key}`: a relationship field needs a resource form.");
    }

    /** `multiple` takes a list of the options, not one. */
    public function typeError(mixed $value, ?object $record, bool $nullable): ?string
    {
        if (! $this->multiple || $this->accepts($value, $record)) {
            return $this->multiple ? null : parent::typeError($value, $record, $nullable);
        }

        return Backend::translator()->translate('The :attribute field must be a list of the options.', ['attribute' => $this->labelText()]);
    }

    /** The relationship rule has already passed, and it takes only string keys; `multiple`, a list of them. */
    protected function accepts(mixed $value, ?object $record): bool
    {
        if ($this->multiple) {
            return is_array($value) && array_is_list($value) && count(array_filter($value, 'is_string')) === count($value);
        }

        return is_string($value);
    }
}
