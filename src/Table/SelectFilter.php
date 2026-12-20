<?php

namespace Kabinet\Table;

use BackedEnum;
use Closure;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\HasLabel;
use Kabinet\Options;
use Kabinet\Relationship;
use LogicException;

/**
 * `filter[status]=draft`: one of the listed options, or with `relationship()` one of the related
 * records the user may see (`filter[category_id]=2`), whose options come from the options endpoint.
 */
class SelectFilter extends Filter
{
    /** @var array<string|int, string>|class-string<BackedEnum&HasLabel>|Closure */
    private array|string|Closure $options = [];

    private ?Relationship $relationship = null;

    /**
     * value => label, an enum, or a closure that returns either: read on each request that needs them.
     *
     * @param  array<string|int, string>|class-string<BackedEnum&HasLabel>|Closure(): array  $options
     */
    public function options(array|string|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /** `relationship`: the model's belongs-to relationship; `title`: the related column people know a record by. */
    public function relationship(string $relationship, string $title): static
    {
        $this->relationship = new Relationship($relationship, $title);

        return $this;
    }

    /**
     * Narrows the options past the related model's policy, as a relationship field's (`RelationshipSelect::scope`).
     * Call it after `relationship`.
     *
     * @param  Closure(object, object): object  $scope
     */
    public function scope(Closure $scope): static
    {
        ($this->relationship ?? throw new LogicException("Filter `{$this->key}`: `scope` narrows a `relationship`; call that first."))->scope($scope);

        return $this;
    }

    public function getRelationship(): ?Relationship
    {
        return $this->relationship;
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        if ($this->relationship) {
            $schema['props']['optionsUrl'] = Relationship::optionsUrl($resource, $this->key);
        } else {
            $schema['props']['options'] = Options::schema($this->options);
        }

        return $schema;
    }

    /** An option's `depends` names only the filter's dependencies: the client sends no other parent. */
    public function validate(string $where): void
    {
        if ($this->options instanceof Closure) {
            return;
        }
        foreach (array_diff(Options::parents($this->options), $this->dependencies()) as $parent) {
            throw new LogicException("{$where} filter `{$this->key}`: an option depends on `{$parent}`, which is not in `depends_on`.");
        }
    }

    public function parse(mixed $value, array $depends): string
    {
        $this->relationship === null || throw new LogicException("Filter `{$this->key}`: a relationship filter narrows a model's query only.");

        return $this->listed($value, $depends);
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        $value = $this->relationship ? $this->related($query, $value, $user, $depends) : $this->listed($value, $depends);
        $this->where($query, $value, fn () => Backend::queries()->where($query, $this->key, '=', $value));
    }

    /** Whether `value` is one of the listed options the parents' values `depends` allow. */
    public function isOptionFor(mixed $value, array $depends): bool
    {
        return is_string($value) && in_array($value, Options::matching($this->options, $depends), true);
    }

    /** Only a listed option reaches the query: the list is the allowlist. */
    protected function listed(mixed $value, array $depends): string
    {
        $this->isOptionFor($value, $depends) || throw new InvalidArgumentException('Not one of the options.');

        return $value;
    }

    /** Another team's record exists, but isn't an option: same message as a made-up one. */
    private function related(object $query, mixed $value, object $user, array $depends): string
    {
        $record = $this->relationship->find(Backend::queries()->model($query), $user, $value, $this->byColumn($depends));

        return $record === null ? throw new InvalidArgumentException('Not one of the options.') : Backend::records()->key($record);
    }
}
