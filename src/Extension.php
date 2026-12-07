<?php

namespace Kabinet;

use Closure;
use Kabinet\Form\Field;
use Kabinet\Table\Column;
use Kabinet\Table\Filter;
use LogicException;
use ReflectionFunction;

/**
 * What other modules add to a resource they don't own (`Kabinet::extend`): fields, columns, filters and
 * actions. The resource places them itself (`Resource::extensionFields()` and its siblings), or they go last.
 * Neither side imports the other.
 */
final class Extension
{
    /** @var array<string, list<array{string, object}>> what each kind holds, each with who added it */
    private array $added = ['fields' => [], 'columns' => [], 'filters' => [], 'actions' => []];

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
