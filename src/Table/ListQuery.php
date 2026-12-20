<?php

namespace Kabinet\Table;

/**
 * The list query from the client: `?page=2&per_page=10&sort=-price&search=desk&filter[active]=true`, and for
 * a relation manager `via[resource]=customers&via[record]=7&via[relation]=orders`: the record whose related
 * records it lists. The panel resolves `via` (`Kabinet::within`) into `parent` and `relation`.
 *
 * Lenient: a bad `page` or `per_page` falls back to its default, as a stale bookmark should, and a
 * `sort`, `search` or `filter` of the wrong shape counts as absent. Their values are checked
 * strictly by `Table::apply` instead, because silently ignoring them would show the user a list
 * that isn't what they asked for.
 *
 * A source (`Source\Lists`) gets it from its table (`Table::resolve`): checked, filter values
 * parsed as their filters read them (a bool, an option, a range `['min' => ?int, 'max' => ?int]`),
 * `perPage` the page size or null for every row, and what the table searches and sums.
 */
final readonly class ListQuery
{
    public function __construct(
        public int $page = 1,
        /** Absent or out of range: the table's own page size. As a source gets it, null: every row. */
        public ?int $perPage = null,
        public ?string $sort = null,
        public ?string $search = null,
        public array $filter = [],
        /** @var list<string> the keys of the columns `search` looks in: the table's searchable ones */
        public array $searchable = [],
        /** @var array<string, list<Summary>> the summaries the table shows, by column key */
        public array $summaries = [],
        /** @var array{resource?: string, record?: string, relation?: string} as the client sent it */
        public array $via = [],
        /** The record whose `relation` the list is narrowed to, once the panel resolved `via`. */
        public ?object $parent = null,
        public ?string $relation = null,
        /** Checked and parsed by the table (`Table::resolve`): what a custom source gets, read again as it is. */
        public bool $resolved = false,
    ) {}

    /** The same query, narrowed to `parent`'s related records in `relation`. */
    public function within(object $parent, string $relation): self
    {
        return new self($this->page, $this->perPage, $this->sort, $this->search, $this->filter, $this->searchable, $this->summaries, $this->via, $parent, $relation);
    }

    /** The column `sort` orders by, without its direction. */
    public function sortKey(): ?string
    {
        return $this->descending() ? substr($this->sort, 1) : $this->sort;
    }

    public function descending(): bool
    {
        return str_starts_with((string) $this->sort, '-');
    }

    /**
     * A list query sent as a string, such as an export's `query`: read as the list endpoint reads its
     * own, blank values as null and text trimmed, as the request middleware leaves them.
     */
    public static function parse(string $query): self
    {
        parse_str($query, $parameters);
        array_walk_recursive($parameters, function (&$value) {
            $value = trim($value) === '' ? null : trim($value);
        });

        return self::of($parameters);
    }

    /** The list query in a request's query string, as the framework parsed and cleaned it. */
    public static function of(array $parameters): self
    {
        $filter = $parameters['filter'] ?? null;

        return new self(
            // Capped: a page past it would overflow the offset; past the last page is empty anyway.
            page: self::integer($parameters['page'] ?? null, max: 1_000_000) ?? 1,
            perPage: self::integer($parameters['per_page'] ?? null, max: 100),
            sort: self::text($parameters['sort'] ?? null),
            search: self::text($parameters['search'] ?? null),
            // `filter[]=x` is a list, not a map of filters.
            filter: is_array($filter) && ! array_is_list($filter) ? $filter : [],
            via: self::via($parameters['via'] ?? null),
        );
    }

    /** `via` of three strings, or none: a part missing or of another shape is no `via` at all. */
    private static function via(mixed $via): array
    {
        $parts = is_array($via) ? array_intersect_key($via, ['resource' => 1, 'record' => 1, 'relation' => 1]) : [];

        return count(array_filter($parts, is_string(...))) === 3 ? $parts : [];
    }

    private static function integer(mixed $value, int $max): ?int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        return $integer === false ? null : $integer;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
