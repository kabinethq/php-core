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

    /** @var list<array{string, string, string, array, int}> tabs added to named tabs blocks: who added it, the tabs' name, the label, the blocks, the order */
    private array $tabs = [];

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
     * A tab for the resource's tabs named `tabs`: where the resource puts them (`extensionTabs('client')`), else
     * at the end of its tabs blocks of that name (`Block::tabs([...], name: 'client')`). `sort` orders the added
     * tabs among themselves.
     */
    public function tab(string $tabs, string $label, array $blocks, int $sort = 0): self
    {
        $this->tabs[] = [$this->origin ?: 'an extension', $tabs, $label, $blocks, $sort];

        return $this;
    }

    /** @return list<array> the tabs added to `name` (`Block::tab`), in their order; marks them placed by hand */
    public function tabsOf(string $name): array
    {
        $this->placed["tabs:{$name}"] = true;

        return $this->addedTo($name);
    }

    /** @return list<array> the tabs added to `name` (`Block::tab`), in their order */
    private function addedTo(string $name): array
    {
        $added = array_values(array_filter($this->tabs, fn (array $tab) => $tab[1] === $name));
        usort($added, fn (array $a, array $b) => $a[4] <=> $b[4]);

        return array_map(fn (array $tab) => Block::tab($tab[2], $tab[3]), $added);
    }

    /**
     * `pages` with the added blocks at the end of theirs and the added tabs where the resource put them
     * (`extensionTabs`), else at the end of their named tabs blocks. A page or tabs the resource doesn't have
     * fails the boot. Tabs blocks lose their names.
     *
     * @param  Closure(): array<string, list<array>>  $build  the resource's `pages`
     * @return array<string, list<array>>
     */
    public function onPages(string $where, Closure $build): array
    {
        $this->placed = array_filter($this->placed, fn (string $kind) => ! str_starts_with($kind, 'tabs:'), ARRAY_FILTER_USE_KEY);
        $pages = $build();
        foreach ($this->blocks as [$origin, $page, $block]) {
            isset($pages[$page]) || throw new LogicException("{$where} has no page `{$page}`; `{$origin}` adds a block to it by `Kabinet::extend`.");
            $pages[$page][] = $block;
        }
        $found = [];
        foreach ($pages as $page => $blocks) {
            $pages[$page] = $this->withTabs("{$where} page `{$page}`", $blocks, $found);
        }
        foreach ($this->tabs as [$origin, $name]) {
            isset($found[$name]) || isset($this->placed["tabs:{$name}"]) || throw new LogicException("{$where} has no tabs `{$name}`; `{$origin}` adds a tab to them by `Kabinet::extend`.");
        }

        return $pages;
    }

    /**
     * `blocks` with the added tabs in their named tabs blocks, at any depth, and the names gone.
     *
     * @param  array<string, true>  $found  the names met so far
     */
    private function withTabs(string $where, array $blocks, array &$found): array
    {
        return array_map(function (array $block) use ($where, &$found) {
            if (isset($block['children'])) {
                $block['children'] = $this->withTabs($where, $block['children'], $found);
            }
            if (($block['type'] ?? null) !== 'tabs') {
                return $block;
            }
            $name = $block['name'] ?? null;
            unset($block['name']);
            if ($name !== null) {
                $found[$name] = true;
                isset($this->placed["tabs:{$name}"]) || $block['tabs'] = [...$block['tabs'], ...$this->addedTo($name)];
            }
            $counts = array_count_values(array_column($block['tabs'], 'label'));
            foreach ($this->tabs as [$origin, , $label]) {
                ($counts[$label] ?? 0) > 1 && throw new LogicException("{$where} tab `{$label}` is there twice; `{$origin}` adds it by `Kabinet::extend`.");
            }
            $block['tabs'] = array_map(fn (array $tab) => [...$tab, 'children' => $this->withTabs($where, $tab['children'], $found)], $block['tabs']);

            return $block;
        }, $blocks);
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
