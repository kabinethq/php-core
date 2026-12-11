<?php

namespace Kabinet\Infolist;

use Kabinet\CustomComponent;
use Kabinet\Label;
use Kabinet\Presentation;
use Kabinet\Relationship;
use Kabinet\Visibility;

/**
 * A read-only value on the view page: a model attribute, or a related record's with a dotted key
 * (`category.name`), as a table column reads it. Subclasses say how it shows.
 *
 * Its own `visible` is optional: `Infolist::for` already hides an entry from whoever may not see the
 * field or column it shows.
 */
abstract class Entry
{
    use CustomComponent, Presentation, Visibility;

    protected array $props = [];

    final public function __construct(public readonly string $key) {}

    /** Labelled from its key until `label()` says otherwise (`Label::from`). */
    public static function make(string $key): static
    {
        return (new static($key))->label(Label::from($key));
    }

    public function label(string $label): static
    {
        $this->props['label'] = $label;

        return $this;
    }

    /** A button next to the value copies it as shown. */
    public function copyable(): static
    {
        $this->props['copyable'] = true;

        return $this;
    }

    /** The relationship a dotted key reads through, such as `category` for `category.name`. */
    public function relationship(): ?Relationship
    {
        return str_contains($this->key, '.') ? new Relationship(...explode('.', $this->key, 2)) : null;
    }

    /** The column's value as the client gets it. */
    public function present(mixed $value): mixed
    {
        return $value;
    }

    public function schema(): array
    {
        return $this->componentSchema($this->props);
    }
}
