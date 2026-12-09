<?php

namespace Kabinet;

use InvalidArgumentException;

/**
 * Renders a field, a column or an entry by the app's own frontend component instead of the built-in
 * one (`component`). Shared, so all three check the name and merge the props alike.
 */
trait CustomComponent
{
    /** The app's own component, with the props it adds. */
    private ?string $component = null;

    private array $componentProps = [];

    /**
     * Renders it by the app's own frontend component, named `vendor/Component` (such as
     * `acme/ColorPicker`), which gets `props` besides its own. The server still treats it as what it
     * was built as: the component changes how it looks, not what it accepts, sorts or sums.
     */
    public function component(string $name, array $props = []): static
    {
        if ($this->keepsComponent()) {
            throw new InvalidArgumentException(Protocol::name($this)." `{$this->key}`: a file keeps its component.");
        }
        if (preg_match('~^[a-z][a-z0-9-]*/[A-Z][A-Za-z0-9]*$~', $name) !== 1) {
            throw new InvalidArgumentException(Protocol::name($this)." `{$this->key}`: a custom component is named `vendor/Component`, not `{$name}`.");
        }
        $this->component = $name;
        $this->componentProps = $props;

        return $this;
    }

    /** Whether `component` gave it the app's own. */
    protected function hasComponent(): bool
    {
        return $this->component !== null;
    }

    /** Whether the client finds it by the built-in component, such as a file's URLs. */
    protected function keepsComponent(): bool
    {
        return false;
    }

    /** The schema by the custom component, if any, else by the built-in one it extends (`Protocol::name`). */
    private function componentSchema(array $props): array
    {
        $schema = ['key' => $this->key, 'component' => $this->component ?? Protocol::component(Protocol::name($this))];
        // Its own props win: a component's prop can't claim what the server doesn't do.
        $props = [...$this->componentProps, ...$props];

        return $props ? [...$schema, 'props' => $props] : $schema;
    }
}
