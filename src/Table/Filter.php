<?php

namespace Kabinet\Table;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\CustomComponent;
use Kabinet\Dependencies;
use LogicException;
use Kabinet\Label;
use Kabinet\Visibility;

/** A table filter: a key in `filter[...]` and the condition for the client's value. */
abstract class Filter
{
    use CustomComponent, Visibility;

    private ?string $label = null;

    /** @var array<string, string> the parent filters' keys => the related column each narrows by (`dependsOn`) */
    private array $dependsOn = [];

    /** @var (Closure(object, mixed): void)|null */
    private ?Closure $query = null;

    private mixed $default = null;

    private bool $required = false;

    /** @var (Closure(string|array): ?string)|null the words for a value on the table's chip (`display`) */
    private ?Closure $display = null;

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
     * The value the filter starts with, as the client sends it: an option, `true`, a range's parts
     * (`['min' => 5]`). A closure is asked on every request, such as for the current year.
     *
     * @param  mixed|Closure(): mixed  $value
     */
    public function default(mixed $value): static
    {
        $this->default = $value;

        return $this;
    }

    /** It can't be cleared: without a value in the list query, the list takes `default` (a report's year). */
    public function required(): static
    {
        $this->required = true;

        return $this;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /** `default` as the client sends it: text, or a range's parts as text. */
    public function defaultValue(): string|array|null
    {
        return self::sent($this->default instanceof Closure ? ($this->default)() : $this->default);
    }

    private static function sent(mixed $value): string|array|null
    {
        return match (true) {
            $value === null, is_string($value) => $value,
            is_bool($value) => $value ? 'true' : 'false',
            $value instanceof BackedEnum => (string) $value->value,
            is_array($value) => array_map(self::sent(...), array_filter($value, fn ($part) => $part !== null)),
            default => (string) $value,
        };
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
     * Words the active value on the table's chip, such as a saved query's name for its key: `fn (string $id) =>
     * SavedQuery::find($id)?->name`. It gets the value as sent; null leaves the chip to the client.
     *
     * @param  Closure(string|array): ?string  $display
     */
    public function display(Closure $display): static
    {
        $this->display = $display;

        return $this;
    }

    /** The chip's words for a sent value (`display`); null without them or for a blank value. */
    public function chip(mixed $value): ?string
    {
        $blank = $value === null || $value === '' || $value === [];

        return $this->display === null || $blank || ! (is_string($value) || is_array($value)) ? null : ($this->display)($value);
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
        $props = array_filter(['label' => $this->label, 'depends_on' => $this->dependencies(), 'default' => $this->defaultValue(), 'required' => $this->required]);

        return $this->componentSchema($props);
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
