<?php

namespace Kabinet\Form;

use Kabinet\Morph;
use Kabinet\Relationship;
use Kabinet\Validation\Rule;
use LogicException;

/**
 * A morph-to relationship, such as a comment's `commentable`: a record of one of several resources, picked as
 * its type, then the record (`Morph`). The value is `{type, key}`, the type a resource's name, or null.
 */
class MorphToSelect extends Field
{
    protected const EXPECTS = 'one of the options';

    private ?Morph $morph = null;

    /**
     * The resources whose records it may name, each with the column people know a record by, such as
     * `[ProductResource::class => 'name', SupplierResource::class => 'name']`.
     *
     * @param  array<class-string<\Kabinet\Resource>, string>  $types
     */
    public function types(array $types): static
    {
        $this->morph = new Morph($this->key, $types);

        return $this;
    }

    public function validate(string $where): void
    {
        $this->morph()->validate("{$where} field `{$this->key}`");
    }

    public function picker(?string $type): ?Relationship
    {
        return $type === null ? null : $this->morph()->relationship($type);
    }

    public function schema(string $resource): array
    {
        $types = [];
        foreach ($this->morph()->labels() as $name => $label) {
            $types[] = ['value' => $name, 'label' => $label, 'optionsUrl' => Relationship::optionsUrl($resource, $this->key).'?type='.rawurlencode($name)];
        }
        $schema = parent::schema($resource);
        $schema['props']['types'] = $types;

        return $schema;
    }

    public function presentFrom(array $values): array
    {
        return $this->morph()->isIn($values) ? [$this->key => $this->morph()->of($values)] : [];
    }

    public function columns(mixed $value): array
    {
        return $this->morph()->columns($value);
    }

    /** Like `Relationship::rule`: a record of its type the user may see. Any other shape is the type error. */
    public function rules(?object $record, bool $required, object $user): array
    {
        $rule = Rule::of(function (mixed $value) use ($user) {
            if (! $this->accepts($value, null)) {
                return null;
            }

            return $this->morph()->relationship($value['type'])->find('', $user, $value['key']) === null ? 'The selected :attribute is invalid.' : null;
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
            && $this->morph()->offers($value['type']);
    }

    private function morph(): Morph
    {
        return $this->morph ?? throw new LogicException("Field `{$this->key}`: a morph-to field needs `types`.");
    }
}
