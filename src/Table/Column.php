<?php

namespace Kabinet\Table;

use Closure;
use Kabinet\Backend;
use Kabinet\CustomComponent;
use Kabinet\Label;
use Kabinet\Presentation;
use Kabinet\Relationship;
use Kabinet\Scope;
use Kabinet\Visibility;

/**
 * A table column over a model attribute, or over a related record's attribute with a dotted key
 * (`category.name`). Subclasses add what their kind of cell supports.
 */
abstract class Column
{
    use CustomComponent, Presentation, Visibility;

    protected array $props = [];

    private bool $sortable = false;

    /** @var (Closure(object, string): void)|null */
    private ?Closure $sortBy = null;

    private ?Relationship $reference = null;

    final public function __construct(public readonly string $key) {}

    /** Labelled from its key until `label()` says otherwise (`Label::from`). */
    public static function make(string $key): static
    {
        return (new static($key))->label(Label::from($key));
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    /**
     * Lets the client sort by it: by its database column, or by the app's own `sortBy`, such as an
     * expression for a computed column. `sortBy` gets the query and the direction, `asc` or `desc`.
     *
     * @param  (Closure(object, string): void)|null  $sortBy
     */
    public function sortable(?Closure $sortBy = null): static
    {
        $this->sortable = true;
        $this->sortBy = $sortBy;

        return $this->prop('sortable', true);
    }

    /** A CSS length (`8rem`, `20%`), passed through as is; columns without one share what is left. */
    public function width(string $width): static
    {
        return $this->prop('width', $width);
    }

    /** A button next to the value copies it as shown. */
    public function copyable(): static
    {
        return $this->prop('copyable', true);
    }

    /** The user may hide the column, or with `hidden` show it, in the table's settings; the choice stays in the browser. */
    public function toggleable(bool $hidden = false): static
    {
        return $this->prop('toggleable', $hidden ? 'hidden' : 'shown');
    }

    /** Shows filter `key` in the column's header instead of the filter bar (`props.filter`): the same filter, the same query. */
    public function filter(string $key): static
    {
        return $this->prop('filter', $key);
    }

    /** The filter the column's header shows, if any. */
    public function getFilter(): ?string
    {
        return $this->props['filter'] ?? null;
    }

    /** Lets the user change the form's field `key` from the column's cell, with the fields that depend on it (`props.edit`). */
    public function edit(string $key): static
    {
        return $this->prop('edit', $key);
    }

    /** The form field the column's cell edits, if any. */
    public function getEdit(): ?string
    {
        return $this->props['edit'] ?? null;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    /** Whether it sorts by the app's own query rather than a database column. */
    public function sortsByQuery(): bool
    {
        return $this->sortBy !== null;
    }

    /** Orders `query` by it for `user`; the direction reaches the query only as one of the two words. */
    public function sort(object $query, bool $descending, object $user): void
    {
        if ($this->sortBy === null) {
            Backend::queries()->orderBy($query, $this->key, $descending, fn (object $related) => Scope::related($user, $related));
        } else {
            ($this->sortBy)($query, $descending ? 'desc' : 'asc');
        }
    }

    /**
     * Shows the record of `resource` the column's key names, by its value `title`, such as
     * `TextColumn::make('warehouse_code')->to(WarehouseResource::class, 'name')`: for any source that
     * finds records by key (`Source\Finds`), one `findMany` per list (`Relationship::to`).
     *
     * @param  class-string<\Kabinet\Resource>  $resource
     */
    public function to(string $resource, string $title): static
    {
        $this->reference = Relationship::to($resource, $title);

        return $this;
    }

    /**
     * The relationship a dotted key reads through, such as `category` for `category.name`, or the
     * reference `to` names.
     *
     * Searchable through the related model's scope, and sortable through a to-one relation: by the related value,
     * a subquery per row (`Queries::orderBy`).
     */
    public function relationship(): ?Relationship
    {
        return $this->reference ?? (str_contains($this->key, '.') ? new Relationship(...explode('.', $this->key, 2)) : null);
    }

    public function isSearchable(): bool
    {
        return false;
    }

    /** @return list<Summary> */
    public function summaries(): array
    {
        return [];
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

    protected function prop(string $name, mixed $value): static
    {
        $this->props[$name] = $value;

        return $this;
    }
}
