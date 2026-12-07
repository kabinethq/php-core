<?php

namespace Kabinet\Form;

use Kabinet\Relationship;
use LogicException;

/** A foreign key, picked from the related records the user may see; options come from the options endpoint. */
class RelationshipSelect extends Field
{
    protected const EXPECTS = 'one of the options';

    private Relationship $relationship;

    /** `relationship`: the model's belongs-to relationship; `title`: the related column people know a record by. */
    public function relationship(string $relationship, string $title): static
    {
        $this->relationship = new Relationship($relationship, $title);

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

    public function getRelationship(): Relationship
    {
        return $this->relationship;
    }

    public function validate(string $where): void
    {
        $this->relationship->validate("{$where} field `{$this->key}`");
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        $schema['props']['optionsUrl'] = Relationship::optionsUrl($resource, $this->key);

        return $schema;
    }

    public function rules(?object $record, bool $required, object $user): array
    {
        return [...parent::rules($record, $required, $user), $this->relationship->rule($this->model($record), $user)];
    }

    /** The same options as the options endpoint gives for these parents' values. */
    public function isOptionFor(mixed $value, array $depends, ?object $record, object $user): bool
    {
        return $this->relationship->find($this->model($record), $user, $value, $depends) !== null;
    }

    /** The model the relationship hangs off; a reference (`to`) needs none. */
    private function model(?object $record): string
    {
        return $this->relationship->isReference() ? '' : ($record ?? self::noRecord($this->key))::class;
    }

    /** A foreign key travels as a key: a string, whatever the column holds. */
    public function present(mixed $value): mixed
    {
        return $value === null ? null : (string) $value;
    }

    /** ponytail: needs the model the relationship hangs off; an action's form has none, so no relationship fields there yet. */
    private static function noRecord(string $key): never
    {
        throw new LogicException("Field `{$key}`: a relationship field needs a resource form.");
    }

    /** The relationship rule has already passed, and it takes only string keys. */
    protected function accepts(mixed $value, ?object $record): bool
    {
        return is_string($value);
    }
}
