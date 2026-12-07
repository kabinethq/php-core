<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Relationship;
use Kabinet\Validation\Rule;
use LogicException;

/**
 * A morph-to relationship, such as a comment's `commentable`: a record of one of several resources,
 * picked as its type, then the record. The value is `{type, key}`, the type a resource's name; it is
 * stored in the model's `{key}_type` (as the framework names the model there: `Relations::morphType`) and `{key}_id`.
 *
 * Each type picks through its resource (`Relationship::to`), as the user sees its records there.
 *
 * ponytail: the columns follow Laravel's `morphs()` naming; take them as arguments when an app names them otherwise.
 */
class MorphToSelect extends Field
{
    protected const EXPECTS = 'one of the options';

    /** @var array<string, array{relationship: Relationship, morph: string, label: string}> by resource name */
    private array $types = [];

    /**
     * The resources whose records it may name, each with the column people know a record by, such as
     * `[ProductResource::class => 'name', SupplierResource::class => 'name']`.
     *
     * @param  array<class-string<\Kabinet\Resource>, string>  $types
     */
    public function types(array $types): static
    {
        foreach ($types as $resource => $title) {
            if ($resource::MODEL === '') {
                throw new LogicException("Field `{$this->key}`: `{$resource}` has no model to store as a morph type.");
            }
            $this->types[$resource::NAME] = [
                'relationship' => Relationship::to($resource, $title),
                'morph' => Backend::relations()->morphType($resource::MODEL),
                'label' => $resource::LABEL,
            ];
        }

        return $this;
    }

    public function validate(string $where): void
    {
        if ($this->types === []) {
            throw new LogicException("{$where} field `{$this->key}`: a morph-to field needs `types`.");
        }
        foreach ($this->types as $type) {
            $type['relationship']->validate("{$where} field `{$this->key}`");
        }
    }

    public function picker(?string $type): ?Relationship
    {
        return $type === null ? null : ($this->types[$type]['relationship'] ?? null);
    }

    public function schema(string $resource): array
    {
        $types = [];
        foreach ($this->types as $name => $type) {
            $types[] = ['value' => $name, 'label' => $type['label'], 'optionsUrl' => Relationship::optionsUrl($resource, $this->key).'?type='.rawurlencode($name)];
        }
        $schema = parent::schema($resource);
        $schema['props']['types'] = $types;

        return $schema;
    }

    public function presentFrom(array $values): array
    {
        if (! array_key_exists("{$this->key}_type", $values)) {
            return [];
        }
        $morph = $values["{$this->key}_type"];
        $id = $values["{$this->key}_id"] ?? null;
        foreach ($this->types as $name => $type) {
            if ($morph === $type['morph'] && $id !== null) {
                return [$this->key => ['type' => $name, 'key' => (string) $id]];
            }
        }

        // A type it doesn't offer shows as none: the user can't see what it is.
        return [$this->key => null];
    }

    public function columns(mixed $value): array
    {
        return [
            "{$this->key}_type" => $value === null ? null : $this->types[$value['type']]['morph'],
            "{$this->key}_id" => $value['key'] ?? null,
        ];
    }

    /** Like `Relationship::rule`: a record of its type the user may see. Any other shape is the type error. */
    public function rules(?object $record, bool $required, object $user): array
    {
        $rule = Rule::of(function (mixed $value) use ($user) {
            if (! $this->accepts($value, null)) {
                return null;
            }

            return $this->types[$value['type']]['relationship']->find('', $user, $value['key']) === null ? 'The selected :attribute is invalid.' : null;
        });

        return [...parent::rules($record, $required, $user), $rule];
    }

    /** Null is no record; `required` is what asks for one. */
    public function typeError(mixed $value, ?object $record, bool $nullable): ?string
    {
        return parent::typeError($value, $record, true);
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return is_array($value) && count($value) === 2 && is_string($value['type'] ?? null) && is_string($value['key'] ?? null)
            && isset($this->types[$value['type']]);
    }
}
