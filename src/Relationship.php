<?php

namespace Kabinet;

use Kabinet\Source\Finds;
use Kabinet\Table\ListQuery;
use Kabinet\Validation\Rule;
use LogicException;

/**
 * A belongs-to relationship, such as an order's `customer`, whose related records a user sees only
 * through the related model's policy scope. Or a reference (`to`): a foreign key naming a record of
 * another resource, whatever its source, found through that source (`Source\Finds`) as the user
 * finds it there.
 *
 * One `Relationship` backs the form field (its options and its validation), the table column (the
 * related title) and the filter, so all three agree on which records a user may pick.
 */
final class Relationship
{
    // ponytail: a search returns the first 50 matches; page the options if a select needs more.
    private const MAX_OPTIONS = 50;

    /**
     * @param  string  $name  the model's belongs-to relationship, such as `category`
     * @param  string  $title  the related column people know a record by, such as `name`
     * @param  class-string<Resource>|null  $resource  for a reference (`to`): the resource whose records the key names
     */
    public function __construct(public readonly string $name, public readonly string $title, private readonly ?string $resource = null) {}

    /**
     * A foreign key naming a record of `resource` (its source must `Finds`), known by its value `title`:
     * selected through that source, as the user sees its records there, never through a model's relations.
     *
     * @param  class-string<Resource>  $resource
     */
    public static function to(string $resource, string $title): self
    {
        return new self('', $title, $resource);
    }

    /** Whether it names records of another resource (`to`) rather than a model's relationship. */
    public function isReference(): bool
    {
        return $this->resource !== null;
    }

    /** The startup check of a reference: its resource's source finds records by key. */
    public function validate(string $where): void
    {
        if ($this->resource !== null && ! $this->target()->source() instanceof Finds) {
            throw new LogicException("{$where}: `{$this->resource}` has no keys to select (its source doesn't implement `Finds`).");
        }
    }

    /**
     * The titles of the records among `keys` that `user` may see, by key: one `findMany`.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function titles(array $keys, object $user): array
    {
        $target = $this->target();
        if ($keys === [] || ! $target->viewableBy($user)) {
            return [];
        }
        $titles = [];
        foreach ($target->findMany($user, $keys) as $record) {
            $titles[$target->key($record)] = $target->values($record)[$this->title] ?? null;
        }

        return $titles;
    }

    /** The referenced resource; registered or not, a resource holds no state of its own. */
    private function target(): Resource
    {
        return new ($this->resource ?? throw new LogicException("Relationship `{$this->name}` is a model's, not a reference."));
    }

    /**
     * The related records `user` may see, of the relationship of `model`, narrowed by the parents'
     * values `depends` (see `Dependencies::of`): a parent's key is a column of the related table,
     * such as a customer's `region_id`, and a parent without a value narrows nothing.
     *
     * A parent's value must already be one the parent accepts (see `Http\Api::options`): a value
     * that isn't a key of the column's type would fail the query, not match nothing.
     *
     * ponytail: the column must share the parent's name; take a closure when an app narrows otherwise.
     *
     * @param  array<string, string>  $depends
     */
    public function scoped(string $model, object $user, array $depends = []): object
    {
        $query = Scope::of($user, Backend::relations()->query($model, $this->name));
        foreach ($depends as $column => $value) {
            Backend::queries()->where($query, $column, '=', $value);
        }

        return $query;
    }

    /** The related record `key` names among those `user` may pick for the parents' values `depends`, or null. */
    public function find(string $model, object $user, mixed $key, array $depends = []): ?object
    {
        if ($this->resource !== null) {
            $target = $this->target();

            return is_string($key) && $target->viewableBy($user) ? $target->find($user, $key) : null;
        }

        return Key::find($this->scoped($model, $user, $depends), $key);
    }

    /**
     * The options matching `search` (literally, ignoring case), ordered by title; or, when `value`
     * is given, that one option, as an edit form shows its current value. Either way only among
     * those the parents' values `depends` allow.
     */
    public function options(string $model, object $user, ?string $search, ?string $value, array $depends = []): array
    {
        if ($this->resource !== null) {
            return $this->referenced($user, $search, $value);
        }
        $queries = Backend::queries();
        if ($value !== null) {
            $records = array_filter([$this->find($model, $user, $value, $depends)]);
        } else {
            $query = $this->scoped($model, $user, $depends);
            if ($search !== null) {
                $queries->contains($query, $this->title, $search);
            }
            $queries->orderBy($query, $this->title);
            $queries->orderByKey($query);
            $records = $queries->take($query, self::MAX_OPTIONS);
        }

        return array_values(array_map(fn (object $record) => ['value' => Key::of($record), 'label' => Backend::records()->get($record, $this->title)], $records));
    }

    /**
     * A reference's options: the referenced resource's list for `search` (its own search, in its own
     * order), or the record `value` names. A target table without search lists its first records.
     */
    private function referenced(object $user, ?string $search, ?string $value): array
    {
        $target = $this->target();
        if (! $target->viewableBy($user)) {
            return [];
        }
        $records = $value !== null
            ? array_filter([$target->find($user, $value)])
            : $target->list($user, new ListQuery(perPage: self::MAX_OPTIONS, search: $target->table()->for($user)->isSearchable() ? $search : null))->records;

        return array_values(array_map(fn (object $record) => ['value' => $target->key($record), 'label' => $target->values($record)[$this->title] ?? null], [...$records]));
    }

    /**
     * Loads the related records of a whole page through the scope: one query, never one per row. A
     * reference loads nothing here: its titles come from its resource (`titles`).
     */
    public function eagerLoad(object $query, object $user): void
    {
        if ($this->resource !== null) {
            return;
        }
        Backend::relations()->eagerLoad($query, $this->name, fn (object $related) => Scope::of($user, $related));
    }

    /** Loads one record's related record through the scope. */
    public function load(object $record, object $user): void
    {
        Backend::relations()->load($record, $this->name, fn (object $related) => Scope::of($user, $related));
    }

    /** The related record's title, or null when there is none the user may see. */
    public function title(object $record): mixed
    {
        $related = Backend::relations()->loaded($record, $this->name);

        return $related === null ? null : Backend::records()->get($related, $this->title);
    }

    /**
     * The validation rule: like an `exists` rule, but through a policy scope instead of a table: a
     * record the user can't see is as invalid as one that doesn't exist.
     */
    public function rule(string $model, object $user): Rule
    {
        return Rule::of(fn (mixed $value) => $this->find($model, $user, $value) === null ? 'The selected :attribute is invalid.' : null);
    }

    /** Where the client fetches a field's options. */
    public static function optionsUrl(string $resource, string $field): string
    {
        return Backend::url("/resources/$resource/fields/$field/options");
    }
}
