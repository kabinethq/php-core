<?php

namespace Kabinet;

use Closure;
use Kabinet\Source\Finds;
use Kabinet\Table\ListQuery;
use Kabinet\Validation\Rule;
use LogicException;

/**
 * A belongs-to relationship, such as an order's `customer`, whose related records a user sees only
 * through the related model's policy scope, when a resource shows that model (`Scope::related`). Or a
 * reference (`to`): a foreign key naming a record of another resource, whatever its source, found
 * through that source (`Source\Finds`) as the user finds it there.
 *
 * One `Relationship` backs the form field (its options and its validation), the table column (the
 * related title) and the filter, so all three agree on which records a user may pick.
 */
final class Relationship
{
    /** Options come a page at a time; the select asks for the next while the user scrolls on. */
    public const OPTIONS_PER_PAGE = 50;

    /**
     * @param  string  $name  the model's belongs-to relationship, such as `category`
     * @param  string  $title  the related column people know a record by, such as `name`
     * @param  class-string<Resource>|null  $resource  for a reference (`to`): the resource whose records the key names
     */
    public function __construct(public readonly string $name, public readonly string $title, private readonly ?string $resource = null) {}

    /** @var (Closure(object, object): object)|null the app's own narrowing of the related query (`scope`) */
    private ?Closure $scope = null;

    /**
     * Narrows the related records further, after the related model's policy (`Scope::related`): `scope` gets the
     * user and the related query and returns it, such as `fn (User $user, Builder $query) => $query->where('active', true)`.
     *
     * @param  Closure(object, object): object  $scope
     */
    public function scope(Closure $scope): self
    {
        $this->scope = $scope;

        return $this;
    }

    public function hasScope(): bool
    {
        return $this->scope !== null;
    }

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
        return array_map(fn (array $one) => $one['title'], $this->found($keys, $user));
    }

    /**
     * `titles` with the records they are of.
     *
     * @param  list<string>  $keys
     * @return array<string, array{title: mixed, record: object}>
     */
    public function found(array $keys, object $user): array
    {
        $target = $this->target();
        if ($keys === [] || ! $target->viewableBy($user)) {
            return [];
        }
        $found = [];
        foreach ($target->findMany($user, $keys) as $record) {
            $found[$target->key($record)] = ['title' => $target->values($record)[$this->title] ?? null, 'record' => $record];
        }

        return $found;
    }

    /** The referenced resource; registered or not, a resource holds no state of its own. */
    public function target(): Resource
    {
        return new ($this->resource ?? throw new LogicException("Relationship `{$this->name}` is a model's, not a reference."));
    }

    /**
     * The related records `user` may see, of the relationship of `model`, narrowed by the parents'
     * values `depends` by the related column each narrows (`Field::byColumn`), such as a customer's
     * `region_id`; a parent without a value narrows nothing.
     *
     * A parent's value must already be one the parent accepts (see `Http\Api::options`): a value
     * that isn't a key of the column's type would fail the query, not match nothing.
     *
     * @param  array<string, string>  $depends
     */
    public function scoped(string $model, object $user, array $depends = []): object
    {
        $query = $this->visible($user, Backend::relations()->query($model, $this->name));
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
     * The options matching `search` (literally, ignoring case), ordered by title, page `page`; or, when
     * `value` is given, that one option, as an edit form shows its current value. Either way only among
     * those the parents' values `depends` allow.
     *
     * @return array{list<array{value: string, label: mixed}>, bool} the options, and whether a next page has more
     */
    public function options(string $model, object $user, ?string $search, ?string $value, array $depends = [], int $page = 1): array
    {
        if ($this->resource !== null) {
            return $this->referenced($user, $search, $value, $page);
        }
        $queries = Backend::queries();
        if ($value !== null) {
            return [$this->choices(array_filter([$this->find($model, $user, $value, $depends)])), false];
        }
        $query = $this->scoped($model, $user, $depends);
        if ($search !== null) {
            $queries->contains($query, $this->title, $search);
        }
        $queries->orderBy($query, $this->title);
        $queries->orderByKey($query);
        [$records, $total] = $queries->page($query, self::OPTIONS_PER_PAGE, $page);

        return [$this->choices($records), $page * self::OPTIONS_PER_PAGE < $total];
    }

    /** @param  iterable<object>  $records */
    private function choices(iterable $records): array
    {
        return array_values(array_map(fn (object $record) => ['value' => Key::of($record), 'label' => Backend::records()->get($record, $this->title)], [...$records]));
    }

    /**
     * A reference's options: the referenced resource's list for `search` (its own search, in its own
     * order), page `page`, or the record `value` names. A target table without search lists its first records.
     */
    private function referenced(object $user, ?string $search, ?string $value, int $page): array
    {
        $target = $this->target();
        if (! $target->viewableBy($user)) {
            return [[], false];
        }
        $choices = fn (iterable $records) => array_values(array_map(
            fn (object $record) => ['value' => $target->key($record), 'label' => $target->values($record)[$this->title] ?? null],
            [...$records],
        ));
        if ($value !== null) {
            return [$choices(array_filter([$target->find($user, $value)])), false];
        }
        $listed = $target->list($user, new ListQuery(page: $page, perPage: self::OPTIONS_PER_PAGE, search: $target->extendedTable()->for($user)->isSearchable() ? $search : null));

        return [$choices($listed->records), $listed->total !== null && $page * self::OPTIONS_PER_PAGE < $listed->total];
    }

    /**
     * Loads the related records of a whole page through the scope: one query, never one per row (a to-many
     * relation's: two). A reference loads nothing here: its titles come from its resource (`titles`).
     */
    public function eagerLoad(object $query, object $user): void
    {
        if ($this->resource !== null) {
            return;
        }
        Backend::relations()->eagerLoad($query, $this->name, $this->visibleTo($user));
    }

    /** Loads one record's related records through the scope. */
    public function load(object $record, object $user): void
    {
        Backend::relations()->load($record, $this->name, $this->visibleTo($user));
    }

    /** The related records `user` may see, by title: a to-many relation's titles are listed in this order. */
    private function visibleTo(object $user): Closure
    {
        return function (object $related) use ($user) {
            $related = $this->visible($user, $related);
            Backend::queries()->orderBy($related, $this->title);
            Backend::queries()->orderByKey($related);

            return $related;
        };
    }

    /** The one related record loaded for `record`, or null: none the user may see, or a to-many relation's. */
    public function one(object $record): ?object
    {
        $related = Backend::relations()->loaded($record, $this->name);

        return is_object($related) ? $related : null;
    }

    /**
     * The related record's title, or null when there is none the user may see. A to-many relation's (such as
     * a supplier's `products.name`): the titles of those the user may see, as a list.
     */
    public function title(object $record): mixed
    {
        $related = Backend::relations()->loaded($record, $this->name);
        $records = Backend::records();

        return match (true) {
            $related === null => null,
            is_array($related) => array_map(fn (object $one) => $records->get($one, $this->title), $related),
            default => $records->get($related, $this->title),
        };
    }

    /**
     * The validation rule: like an `exists` rule, but through a policy scope instead of a table: a
     * record the user can't see is as invalid as one that doesn't exist.
     */
    public function rule(string $model, object $user): Rule
    {
        return Rule::of(fn (mixed $value) => $this->find($model, $user, $value) === null ? 'The selected :attribute is invalid.' : null);
    }

    /** `rule` for a list of keys (`RelationshipSelect::multiple`): each one a record the user may pick. Other values are the field's type error. */
    public function everyRule(string $model, object $user): Rule
    {
        return Rule::of(function (mixed $keys) use ($model, $user) {
            // Anything but a list of string keys is the field's type error (`RelationshipSelect::accepts`).
            if (! is_array($keys) || ! array_is_list($keys) || count(array_filter($keys, 'is_string')) !== count($keys)) {
                return null;
            }
            foreach ($keys as $key) {
                if ($this->find($model, $user, $key) === null) {
                    return 'The selected :attribute is invalid.';
                }
            }

            return null;
        });
    }

    /**
     * The keys of the records `record`'s many-to-many relationship links, among those `user` may see,
     * ordered by title.
     *
     * @return list<string>
     */
    public function linked(object $record, object $user): array
    {
        $query = $this->linking($record, $user);
        Backend::queries()->orderBy($query, $this->title);
        Backend::queries()->orderByKey($query);

        return array_map('strval', Backend::queries()->keys($query));
    }

    /**
     * Links `record` to exactly the records `keys` names among those `user` may see: links the missing, unlinks
     * the rest of the visible ones. A link to a record the user can't see stays, as they never saw it.
     *
     * @param  list<string>  $keys  already checked (`everyRule`)
     */
    public function sync(object $record, array $keys, object $user): void
    {
        $relations = Backend::relations();
        $unlinked = [];
        foreach (Backend::queries()->each($this->linking($record, $user)) as $linked) {
            if (! in_array(Key::of($linked), $keys, true)) {
                $unlinked[] = $linked;
            }
        }
        if ($unlinked !== []) {
            $relations->detach($record, $this->name, $unlinked);
        }
        $records = array_values(array_filter(array_map(fn (string $key) => $this->find($record::class, $user, $key), $keys)));
        if ($records !== []) {
            $relations->attach($record, $this->name, $records);
        }
    }

    /** The records `record`'s relationship links, among those `user` may see. */
    private function linking(object $record, object $user): object
    {
        $relations = Backend::relations();

        return $this->visible($user, $relations->within($relations->query($record::class, $this->name), $record, $this->name));
    }

    /** The related records of `query` that `user` may see: the related model's policy (`Scope::related`), then the app's `scope`. */
    private function visible(object $user, object $query): object
    {
        $query = Scope::related($user, $query);

        return $this->scope === null ? $query : ($this->scope)($user, $query);
    }

    /** Where the client fetches a field's options. */
    public static function optionsUrl(string $resource, string $field): string
    {
        return Backend::url("/resources/$resource/fields/$field/options");
    }
}
