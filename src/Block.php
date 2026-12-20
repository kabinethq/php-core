<?php

namespace Kabinet;

/**
 * The blocks a page is built from (`Page`, a resource's `pages()`), as their protocol JSON.
 * A block names a resource, or a resource's metric, and uses its endpoints and policy, so a page needs
 * no data API of its own.
 * `Kabinet::layout` drops what a user may not see. Optional keys without a value are left out.
 */
final class Block
{
    /** Panels one after another. */
    public static function section(array $children, ?string $label = null, ?string $description = null): array
    {
        return self::omitNull(['type' => 'section', 'label' => $label, 'description' => $description, 'children' => $children]);
    }

    /**
     * Without `columns`: one row, a column per child. A number 1..12: that many equal columns, children
     * wrap. Weights 1..12, one per child (`[2, 10]`): one row; a child the user may not see takes its weight along.
     *
     * @param  int|list<int>|null  $columns
     */
    public static function grid(array $children, int|array|null $columns = null): array
    {
        return self::omitNull(['type' => 'grid', 'columns' => $columns, 'children' => $children]);
    }

    /** @param  list<array{label: string, children: list<array>}>  $tabs  from `Block::tab` */
    /** `name` lets modules add tabs to these (`Extension::tab`); it stays on the server. */
    public static function tabs(array $tabs, ?string $name = null): array
    {
        return self::omitNull(['type' => 'tabs', 'tabs' => $tabs, 'name' => $name]);
    }

    public static function tab(string $label, array $children): array
    {
        return ['label' => $label, 'children' => $children];
    }

    /**
     * A resource's list. `filters` are fixed `filter[…]` values the UI hides: they narrow, they don't
     * secure. `actions` picks which of the resource's actions it offers (null: all). `record_filter`
     * makes it a relation manager: the filter that gets the page record's key. `id` names the table for
     * other blocks of the page; `master` (from `Block::master`) makes it a detail of another table.
     * `formMode` (`page`, `modal` or `drawer`): how a record opened from this table shows, over the
     * resource's `FORM_MODE` — say, a relation manager opening drawers where the list opens pages. `viewMode`:
     * how a record's view page opened from it shows, over `formMode`.
     */
    public static function table(
        string $resource,
        ?array $filters = null,
        ?array $actions = null,
        ?string $recordFilter = null,
        ?string $id = null,
        ?array $master = null,
        ?string $formMode = null,
        ?string $viewMode = null,
        ?array $columns = null,
        string|false|null $heading = null,
        ?int $perPage = null,
    ): array {
        return self::omitNull([
            'type' => 'table', 'id' => $id, 'resource' => $resource, 'master' => $master,
            'filters' => $filters, 'actions' => $actions, 'record_filter' => $recordFilter,
            'open' => $formMode === null && $viewMode === null ? null : self::omitNull(['form' => $formMode, 'view' => $viewMode]),
            'columns' => $columns, 'heading' => $heading, 'per_page' => $perPage,
        ]);
    }

    /**
     * A relation manager: `resource`'s records in the page record's to-many `relation` — a model's
     * has-many (or morph-many), or many-to-many with attach and detach. Only on a resource's view and
     * edit pages; the relation's model is `resource`'s. `pivot`: a many-to-many link's own values (the pivot
     * table's columns), as form fields: asked when attaching, shown as columns, edited per row.
     *
     * @param  list<Form\Field>|null  $pivot
     */
    public static function relation(string $relation, string $resource, ?array $filters = null, ?array $actions = null, ?string $formMode = null, ?string $viewMode = null, ?array $columns = null, string|false|null $heading = null, ?int $perPage = null, ?array $pivot = null): array
    {
        return [...self::table($resource, $filters, $actions, formMode: $formMode, viewMode: $viewMode, columns: $columns, heading: $heading, perPage: $perPage), 'relation' => self::omitNull(['name' => $relation, 'pivot' => $pivot])];
    }

    /** A detail's link: the key of the row selected in table `block` goes into its `filter[filter]`. */
    public static function master(string $block, string $filter): array
    {
        return ['block' => $block, 'filter' => $filter];
    }

    /** The resource's form: only on its own create and edit pages. */
    public static function form(string $resource): array
    {
        return ['type' => 'form', 'resource' => $resource];
    }

    /** The resource's infolist: only on its own view page. */
    public static function infolist(string $resource): array
    {
        return ['type' => 'infolist', 'resource' => $resource];
    }

    /** Record actions of the page's record; header or footer by where it sits in the tree. */
    public static function actions(string $resource, array $names): array
    {
        return ['type' => 'actions', 'resource' => $resource, 'names' => $names];
    }

    /**
     * A metric of a resource (`Resource::metrics`) by name: the panel fills in what it shows. `table`, the
     * `id` of a table of the metric's resource on the same page: the metric counts what that table's
     * filters and search select.
     */
    public static function metric(string $name, ?string $table = null): array
    {
        return self::omitNull(['type' => 'metric', 'name' => $name, 'table' => $table]);
    }

    /**
     * The app's or a plugin's own frontend component, named `vendor/Component`, with `props`: a screen of its
     * own (a file library, a report) on a page. It talks to the page's `endpoints()`; the server shows it to
     * whoever may open the page.
     */
    public static function component(string $name, array $props = []): array
    {
        if (preg_match('~^[a-z][a-z0-9-]*/[A-Z][A-Za-z0-9]*$~', $name) !== 1) {
            throw new \InvalidArgumentException("A component block is named `vendor/Component`, not `{$name}`.");
        }

        return $props === [] ? ['type' => 'component', 'component' => $name] : ['type' => 'component', 'component' => $name, 'props' => $props];
    }

    /** @internal @return list<array> the tree's leaf blocks (`table`, `form`, `infolist`, `actions`, `metric`), in order */
    public static function leaves(array $blocks): array
    {
        return array_merge(...array_map(fn (array $block) => match (true) {
            $block['type'] === 'tabs' => self::leaves(array_merge(...array_column($block['tabs'], 'children'))),
            isset($block['children']) => self::leaves($block['children']),
            default => [$block],
        }, $blocks));
    }

    private static function omitNull(array $block): array
    {
        return array_filter($block, fn ($value) => $value !== null);
    }
}
