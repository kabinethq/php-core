<?php

namespace Kabinet\Form;

use Kabinet\Label;

/** One kind of a Builder's rows: its `name` is the row's `type`, its fields the row's other keys. */
final class BuilderBlock
{
    private string $label;

    /** @var list<Field> */
    private array $fields = [];

    private function __construct(public readonly string $name)
    {
        $this->label = Label::from($name);
    }

    public static function make(string $name): self
    {
        return new self($name);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The fields a Repeater's row may have.
     *
     * @param  list<Field>  $fields
     */
    public function fields(array $fields): self
    {
        $this->fields = $fields;

        return $this;
    }

    /** Its rows checked and kept as a repeater's are, under the builder's `key`. */
    public function rows(string $key): Repeater
    {
        return Repeater::make($key)->fields($this->fields);
    }

    public function schema(string $resource): array
    {
        return ['name' => $this->name, 'label' => $this->label, 'fields' => $this->rows('')->schema($resource)['props']['fields']];
    }
}
