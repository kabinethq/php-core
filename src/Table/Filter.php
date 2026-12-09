<?php

namespace Kabinet\Table;

use Closure;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Dependencies;
use LogicException;
use Kabinet\Label;
use Kabinet\Protocol;
use Kabinet\Visibility;

/** A table filter: a key in `filter[...]` and the condition for the client's value. */
abstract class Filter
{
    use Visibility;

    private ?string $label = null;

    /** @var array<string, string> the parent filters' keys => the related column each narrows by (`dependsOn`) */
    private array $dependsOn = [];

    /** @var (Closure(object, mixed): void)|null */
    private ?Closure $query = null;

    final public function __construct(public readonly string $key) {}

    /** Labelled from its key until `label()` says otherwise (`Label::from`). */
    public static function make(string $key): static
    {
        return (new static($key))->label(Label::from($key));
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /**
     * The other filters whose values narrow this one's options (`props.depends_on`): a list request
     * checks this filter's value against the options their values in the same request allow. A
     * relationship's options are narrowed by the related column of the same name, or of the name a key
     * maps to, as a field's (`Field::dependsOn`).
     *
     * @param  array<int|string, string>  $keys  filter keys, or filter key => related column
     */
    public function dependsOn(array $keys): static
    {
        $this->dependsOn = Dependencies::columns($keys);

        return $this;
    }

    /** The parent filters' values `depends` (`Dependencies::of`) by the related column each narrows. */
    public function byColumn(array $depends): array
    {
        return Dependencies::byColumn($depends, $this->dependsOn);
    }

    /**
     * Narrows by the app's own query instead of `where key …`, such as for a computed column. The
     * filter still parses and checks the value as its kind does; `query` gets the query and the value
     * as parsed: a bool, an option, or a range `['min' => ?int, 'max' => ?int]`.
     *
     * @param  Closure(object, mixed): void  $query
     */
    public function query(Closure $query): static
    {
        $this->query = $query;

        return $this;
    }

    public function hasQuery(): bool
    {
        return $this->query !== null;
    }

    /** Narrows `query` to the parsed `value`: by the app's own query, if any, else `byColumn`. */
    protected function where(object $query, mixed $value, Closure $byColumn): void
    {
        $this->query === null ? $byColumn() : ($this->query)($query, $value);
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return array_keys($this->dependsOn);
    }

    /** The startup check of what only the filter knows; `where` names its table in the message. */
    public function validate(string $where): void {}

    /** `resource` locates endpoints the filter's props point at, such as its options. */
    public function schema(string $resource): array
    {
        $props = array_filter(['label' => $this->label, 'depends_on' => $this->dependencies()]);

        return ['key' => $this->key, 'component' => Protocol::name($this), ...($props ? ['props' => $props] : [])];
    }

    /**
     * `value` as this filter reads it, for a source that queries by itself (`Source\Lists`): a bool,
     * an option, a range. `depends`: the parent filters' values (see `Dependencies::of`).
     *
     * @throws InvalidArgumentException with a human message when `value` doesn't fit this filter
     */
    public function parse(mixed $value, array $depends): mixed
    {
        throw new LogicException("Filter `{$this->key}`: it narrows a model's query only, not a custom source's list.");
    }

    /**
     * Narrows `query` (`Ports\Queries`) to `value`, as `user` may pick it among the options the
     * parent filters' values `depends` allow (see `Dependencies::of`). Client values reach the
     * database only as bound parameters.
     *
     * @throws InvalidArgumentException with a human message when `value` doesn't fit this filter;
     *                                  `query` is unchanged then
     */
    abstract public function apply(object $query, mixed $value, object $user, array $depends): void;

    /**
     * Narrows the whole list `query` as `apply` does. In its own group: a filter's `or` can't
     * reach past the scope.
     *
     * @throws InvalidArgumentException as `apply`
     */
    public function narrow(object $query, mixed $value, object $user, array $depends): void
    {
        Backend::queries()->group($query, fn (object $group) => $this->apply($group, $value, $user, $depends));
    }
}
