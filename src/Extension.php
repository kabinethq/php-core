<?php

namespace Kabinet;

use Closure;
use Kabinet\Form\Field;
use Kabinet\Table\Column;
use Kabinet\Table\Filter;
use LogicException;
use ReflectionFunction;

/**
 * What other modules add to a resource they don't own (`Kabinet::extend`): fields, columns, filters,
 * actions and page blocks. The resource places fields, columns and filters itself (`Resource::extensionFields()`
 * and its siblings), or they go last; blocks go last on their page. Neither side imports the other.
 */
final class Extension
{
    /** @var array<string, list<array{string, object}>> what each kind holds, each with who added it */
    private array $added = ['fields' => [], 'columns' => [], 'filters' => [], 'actions' => []];

    /** @var list<array{string, string, array}> blocks added to the resource's pages: who added it, the page, the block */
    private array $blocks = [];

    /** @var array<string, true> the kinds the resource placed itself while building its form or table */
    private array $placed = [];

    /** Who is adding now: the class whose closure `Kabinet::extend` runs, named in boot errors. */
    private string $origin = '';

    public function fields(Field ...$fields): self
    {
        return $this->add('fields', $fields);
    }

    public function columns(Column ...$columns): self
    {
        return $this->add('columns', $columns);
    }

    public function filters(Filter ...$filters): self
    {
        return $this->add('filters', $filters);
    }

    public function actions(Action ...$actions): self
    {
        return $this->add('actions', $actions);
    }

    /**
     * Blocks (`Block`) for the end of the resource's page `page` (`edit`, `view`…), such as a relation
     * manager of the module's own resource: `->blocks('edit', Block::relation('commissions', 'commissions'))`.
     */
    public function blocks(string $page, array ...$blocks): self
    {
        foreach ($blocks as $block) {
            $this->blocks[] = [$this->origin ?: 'an extension', $page, $block];
        }

        return $this;
    }

    /**
     * `pages` with the added blocks at the end of theirs. A page the resource doesn't have fails the boot.
     *
     * @param  array<string, list<array>>  $pages
     * @return array<string, list<array>>
     */
    public function onPages(string $where, array $pages): array
    {
        foreach ($this->blocks as [$origin, $page, $block]) {
            isset($pages[$page]) || throw new LogicException("{$where} has no page `{$page}`; `{$origin}` adds a block to it by `Kabinet::extend`.");
            $pages[$page][] = $block;
        }

        return $pages;
    }

    /**
     * Fails the boot when an added relation manager's relation is on its page twice.
     *
     * @param  array<string, list<string>>  $relations  every relation each page lists, extensions included
     */
    public function checkBlockClashes(string $where, array $relations): void
    {
        foreach ($this->blocks as [$origin, $page, $block]) {
            $name = $block['relation']['name'] ?? null;
            if ($name !== null && count(array_keys($relations[$page] ?? [], $name, true)) > 1) {
                throw new LogicException("{$where} page `{$page}` relation `{$name}` is there twice; `{$origin}` adds it by `Kabinet::extend`.");
            }
        }
    }

    /** Runs a module's `add` on this extension, remembering the module by its closure's class. */
    public function addBy(Closure $add): void
    {
        $this->origin = (new ReflectionFunction($add))->getClosureScopeClass()?->getName() ?? 'an extension';
        $add($this);
        $this->origin = '';
    }

    /** @return list<object> the `kind` added so far, in registration order; marks it placed */
    public function take(string $kind): array
    {
        $this->placed[$kind] = true;

        return array_column($this->added[$kind], 1);
    }

    /** Whether the resource placed `kind` since the last call; clears the mark. */
    public function wasPlaced(string $kind): bool
    {
        $placed = isset($this->placed[$kind]);
        unset($this->placed[$kind]);

        return $placed;
    }

    /**
     * Fails the boot when an added item's key is there twice: the resource's own, or another module's.
     *
     * @param  list<string>  $keys  every key of `kind` in the resource, extensions included
     */
    public function checkClashes(string $where, string $kind, array $keys): void
    {
        $counts = array_count_values($keys);
        foreach ($this->added[$kind] as [$origin, $item]) {
            $key = $item instanceof Action ? $item->name : $item->key;
            if (($counts[$key] ?? 0) > 1) {
                throw new LogicException("{$where} `{$key}` is there twice; `{$origin}` adds it by `Kabinet::extend`.");
            }
        }
    }

    /** @param list<object> $items */
    private function add(string $kind, array $items): self
    {
        foreach ($items as $item) {
            $this->added[$kind][] = [$this->origin ?: 'an extension', $item];
        }

        return $this;
    }
}
