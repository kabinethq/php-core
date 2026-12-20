<?php

namespace Kabinet\Table;

use Closure;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Dependencies;
use Kabinet\Form\Field;
use Kabinet\Form\Form;
use Kabinet\Scope;
use Kabinet\Validation\ValidationError;
use LogicException;

/**
 * Columns and filters that render a JSON schema and turn the client's list query into a query (`Ports\Queries`).
 *
 * The client may sort, search and filter only through what the table declares: an unknown sort or
 * filter key is a 422, and client values only ever reach the database as bound parameters.
 */
final class Table
{
    /** @var list<Column> */
    private array $columns = [];

    /** @var list<Filter> */
    private array $filters = [];

    /** Null: the panel's (`Backend::tables`), as for the look below. */
    private ?int $perPage = null;

    /** @var list<int>|null */
    private ?array $perPageOptions = null;

    private ?int $refresh = null;

    private bool $paginated = true;

    private bool $countsTotal = true;

    private bool $searchable = true;

    /** @var (Closure(object, string): void)|null */
    private ?Closure $search = null;

    /** @var (Closure(object, array<string, mixed>): void)|null */
    private ?Closure $query = null;

    /** Null: as the panel says (`Backend::filtersDropdown`). */
    private ?bool $filtersDropdown = null;

    /** Null: as the panel says (`Backend::actionsColumn`); false: none; else its buttons. */
    private array|false|null $actionsColumn = null;

    /** Null: as the panel says; else whether the column's buttons go in the row's menu. */
    private ?bool $actionsMenu = null;

    /** Null: `view`, else the form. */
    private ?string $opens = null;

    private ?string $density = null;

    /** @var array{header: bool, column: bool}|null */
    private ?array $sticky = null;

    /** @var array{label?: bool, count?: bool, chips?: bool} */
    private array $filterDisplay = [];

    /** The sort when the client asks for none, as `sort` says it: `id`, `-id`. */
    private ?string $defaultSort = null;

    public static function make(): self
    {
        return new self;
    }

    /** @param list<Column> $columns */
    public function columns(array $columns): self
    {
        array_push($this->columns, ...$columns);

        return $this;
    }

    /** @param list<Filter> $filters */
    public function filters(array $filters): self
    {
        array_push($this->filters, ...$filters);

        return $this;
    }

    /** The columns and filters `user` may see: the table as they get it, sort it, filter it and sum it. */
    public function for(object $user): self
    {
        $table = clone $this;
        $table->columns = array_values(array_filter($this->columns, fn (Column $column) => $column->isVisibleTo($user)));
        $table->filters = array_values(array_filter($this->filters, fn (Filter $filter) => $filter->isVisibleTo($user)));
        // A column the user can't see doesn't order their list either.
        if ($this->defaultSort !== null && $table->column(ltrim($this->defaultSort, '-')) === null) {
            $table->defaultSort = null;
        }

        return $table;
    }

    /** The order when the client asks for none (`default_sort`), by a sortable column: `->defaultSort('id', 'desc')`. */
    public function defaultSort(string $column, string $direction = 'asc'): self
    {
        in_array($direction, ['asc', 'desc'], true) || throw new LogicException("A table's `defaultSort` direction is `asc` or `desc`, not `{$direction}`.");
        $this->defaultSort = ($direction === 'desc' ? '-' : '').$column;

        return $this;
    }

    /** The page size when the client doesn't ask for one; without it, the panel's (`tables.per_page`, 10). */
    public function perPage(int $perPage): self
    {
        $perPage >= 1 && $perPage <= 100 || throw new LogicException("A table's `perPage` is 1 to 100, as a client's `per_page` is, not {$perPage}.");
        $this->perPage = $perPage;

        return $this;
    }

    /**
     * The page sizes the client offers (`per_page_options`), the table's own among them. Only for the
     * UI: the client may still ask for any `per_page` up to 100.
     *
     * @param  list<int>  $sizes
     */
    public function perPageOptions(array $sizes): self
    {
        $this->perPageOptions = $sizes;

        return $this;
    }

    /** The client asks for the page it shows again every `seconds` (at least 2) while it's on screen. */
    public function refresh(int $seconds): self
    {
        $seconds >= 2 || throw new LogicException("A table's `refresh` is at least 2 seconds, not {$seconds}.");
        $this->refresh = $seconds;

        return $this;
    }

    /** `false`: no search box though columns are searchable, and no global search hits; pickers still search. */
    public function searchable(bool $searchable = true): self
    {
        $this->searchable = $searchable;

        return $this;
    }

    /**
     * The search by the app's own query instead of `LIKE` over the searchable columns, such as an exact match on an
     * indexed column picked by what the term looks like. It narrows a model's query (in its own group), and
     * makes the table searchable without searchable columns.
     *
     * @param  Closure(object, string): void  $search  the query and the term
     */
    public function search(Closure $search): self
    {
        $this->search = $search;

        return $this;
    }

    /**
     * Changes the list's query after its search and filters, given the filter values (the defaults filled in, as
     * the client sends them): eager loads a computed column reads, narrowed by a filter, without N+1.
     *
     * @param  Closure(object, array<string, mixed>): void  $query
     */
    public function query(Closure $query): self
    {
        $this->query = $query;

        return $this;
    }

    /** `compact` rows or `normal` ones, whatever the panel says; the user may switch in the table's settings. */
    public function density(string $density): self
    {
        in_array($density, ['normal', 'compact'], true) || throw new LogicException("A table's density `{$density}`: expected `normal` or `compact`.");
        $this->density = $density;

        return $this;
    }

    /** The header row stays on screen as the rows scroll; with `column`, the first column too. */
    public function sticky(bool $header = true, bool $column = false): self
    {
        $this->sticky = ['header' => $header, 'column' => $column];

        return $this;
    }

    /**
     * What the Filters button shows, its `label` and the `count` of filters set (with neither, its icon alone), and
     * whether the active filters show as `chips` under the toolbar; null keeps the panel's.
     */
    public function filterDisplay(?bool $label = null, ?bool $count = null, ?bool $chips = null): self
    {
        $this->filterDisplay = array_filter(['label' => $label, 'count' => $count, 'chips' => $chips], fn ($value) => $value !== null) + $this->filterDisplay;

        return $this;
    }

    /** The toolbar's filters behind a Filters button next to the search, as Nova shows them; or not, whatever the panel says. */
    public function filtersDropdown(bool $dropdown = true): self
    {
        $this->filtersDropdown = $dropdown;

        return $this;
    }

    /**
     * Rows open by buttons, not a click, unless the panel says otherwise: `true` shows View, Edit and Delete as
     * icons, or name which (`['view', 'edit']`; `[]` for none); the user's rights still hide what they may not do.
     * The row's actions go in one menu; with `menu`, View, Edit and Delete go in it too, above them. `false`: a
     * click opens the row, whatever the panel says.
     */
    public function actionsColumn(bool|array $buttons = true, bool $menu = false): self
    {
        $this->actionsColumn = Backend::actionButtons($buttons);
        $this->actionsMenu = $menu;

        return $this;
    }

    /**
     * Where a click on a row's key goes, or on the row itself without an actions column (`actionsColumn(false)`):
     * `view`, `edit` or the name of a record page (`Resource::recordPages`). By default `view`, or the form without
     * an infolist. Who may not edit the record gets `view` instead of `edit`. The View and Edit buttons stay as
     * they are.
     */
    public function opens(string $page): self
    {
        $this->opens = $page;

        return $this;
    }

    public function getOpens(): ?string
    {
        return $this->opens;
    }

    /**
     * `false`: one list of every row, no pages, for a short report (`paginated: false`). A list with more rows
     * than `Source\Page::LIMIT` is refused, not cut short.
     */
    public function paginated(bool $paginated = true): self
    {
        $this->paginated = $paginated;

        return $this;
    }

    public function isPaginated(): bool
    {
        return $this->paginated;
    }

    /** While filters or a search narrow the list, it also counts every record (`meta.total`): one more query. */
    public function countTotal(bool $count = true): self
    {
        $this->countsTotal = $count;

        return $this;
    }

    public function countsTotal(): bool
    {
        return $this->countsTotal;
    }

    /** The page size `list` asks for, or the table's own; null for a table without pages. */
    public function pageSize(ListQuery $list): ?int
    {
        return $this->paginated ? $list->perPage ?? $this->sizes()[0] : null;
    }

    /** `list` with its page as the source reads it: the page size the table allows (`pageSize`), page 1 when there are no pages. */
    public function paging(ListQuery $list): ListQuery
    {
        $perPage = $this->pageSize($list);

        return new ListQuery($perPage === null ? 1 : $list->page, $perPage, $list->sort, $list->search, $list->filter,
            via: $list->via, parent: $list->parent, relation: $list->relation);
    }

    /**
     * The page size and the sizes offered: the table's, else the panel's. A size of its own joins the panel's sizes.
     *
     * @return array{int, list<int>}
     */
    private function sizes(): array
    {
        $panel = Backend::tablesSetting();
        $perPage = $this->perPage ?? $panel['per_page'];
        $sizes = $this->perPageOptions ?? $panel['per_page_options'];
        if (! in_array($perPage, $sizes, true)) {
            $sizes[] = $perPage;
            sort($sizes);
        }

        return [$perPage, $sizes];
    }

    /** How the table looks, the panel's settings under the table's own: the schema's `ui`. What neither sets is left
     * out, for the theme or the frontend to decide. */
    private function ui(): array
    {
        $panel = Backend::tablesSetting();
        $buttons = $this->actionsColumn ?? $panel['actions']['column'];

        $set = fn (array $look) => array_filter($look, fn ($value) => $value !== null && $value !== []);

        return $set([
            'search' => $this->hasSearchBox(),
            'filters' => $set([...$panel['filters'], ...$this->filterDisplay, 'menu' => $this->filtersDropdown ?? $panel['filters']['menu']]),
            ...($buttons === false ? [] : ['actions' => [
                'column' => $buttons,
                'menu' => $this->actionsColumn !== null ? $this->actionsMenu : $panel['actions']['menu'],
            ]]),
            ...($this->paginated ? ['per_page_options' => $this->sizes()[1]] : []),
            'density' => $this->density ?? $panel['density'],
            'sticky' => $set($this->sticky ?? $panel['sticky']),
        ]);
    }

    /** `resource` locates the options endpoint of relationship filters. */
    public function schema(string $resource): array
    {
        return [
            'columns' => array_map(fn (Column $column) => $column->schema(), $this->columns),
            'filters' => array_map(fn (Filter $filter) => $filter->schema($resource), $this->filters),
            'ui' => $this->ui(),
            'per_page' => $this->sizes()[0],
            ...($this->refresh === null ? [] : ['refresh' => $this->refresh]),
            ...($this->paginated ? [] : ['paginated' => false]),
            ...($this->defaultSort === null ? [] : ['default_sort' => $this->defaultSort]),
            ...($this->opens === null ? [] : ['opens' => $this->opens]),
        ];
    }

    /**
     * The client's list query checked for a source that queries by itself (`Source\Lists`), as `apply`
     * checks it for a model's: every problem at once, as a 422 keyed by parameter. The source gets it
     * with the filters' values parsed, its page (`paging`), and what the table searches and sums.
     *
     * @throws ValidationError
     */
    public function resolve(ListQuery $list, object $user): ListQuery
    {
        $errors = [];
        if ($list->search !== null && ! $this->isSearchable()) {
            $errors['search'] = "This table can't be searched.";
        }

        $values = $this->withDefaults($list->filter);
        $filters = [];
        foreach ($this->parentsFirst($values) as $key => $value) {
            $filter = $this->filter((string) $key);
            if ($filter === null) {
                $errors["filter.$key"] = "There is no filter `$key`.";

                continue;
            }
            if ($value === null) {
                continue;
            }
            $parents = array_filter($filter->dependencies(), fn (string $parent) => ! isset($errors["filter.$parent"]));
            try {
                $filters[$key] = $filter->parse($value, Dependencies::of($values, $parents));
            } catch (InvalidArgumentException $invalid) {
                $errors["filter.$key"] = $invalid->getMessage();
            }
        }

        $sort = $list->sortKey();
        if ($sort !== null && ! $this->column($sort)?->isSortable()) {
            $errors['sort'] = "Can't sort by `$sort`.";
        }

        if ($errors) {
            throw ValidationError::withMessages($errors);
        }
        $paged = $this->paging($list);
        $summaries = array_filter(array_map(fn (Column $column) => $column->summaries(), array_column($this->columns, null, 'key')));

        return new ListQuery(
            $paged->page,
            $paged->perPage,
            $list->sort ?? $this->defaultSort,
            $list->search,
            $filters,
            array_map(fn (Column $column) => $column->key, $this->searchColumns()),
            $summaries,
            resolved: true,
        );
    }

    /**
     * Narrows `query` by the client's search and filters and orders it by the client's sort.
     * Every problem is reported at once, as a 422 keyed by parameter (`sort`, `filter.color`).
     * `user` is who lists: related titles and relationship filters go through their scope.
     *
     * @throws ValidationError
     */
    public function apply(object $query, ListQuery $list, object $user): object
    {
        $queries = Backend::queries();
        $errors = [];

        if ($list->search !== null && $this->search !== null) {
            $queries->group($query, fn (object $group) => ($this->search)($group, $list->search));
        } elseif ($list->search !== null) {
            $columns = array_map(fn (Column $column) => $column->key, $this->searchColumns());
            if ($columns === []) {
                $errors['search'] = "This table can't be searched.";
            } else {
                // A related column through the related scope of `user`, or the record whose key is the term exactly.
                $queries->search($query, $list->search, $columns, fn (object $related) => Scope::related($user, $related));
            }
        }

        $values = $this->withDefaults($list->filter);
        foreach ($this->parentsFirst($values) as $key => $value) {
            $filter = $this->filter((string) $key);
            if ($filter === null) {
                $errors["filter.$key"] = "There is no filter `$key`.";

                continue;
            }
            // A blank control arrives as null (the adapter cleans the query string): no filter.
            if ($value === null) {
                continue;
            }
            // An invalid parent narrows nothing: its own error is the one to show.
            $parents = array_filter($filter->dependencies(), fn (string $parent) => ! isset($errors["filter.$parent"]));
            try {
                $filter->narrow($query, $value, $user, Dependencies::of($values, $parents));
            } catch (InvalidArgumentException $invalid) {
                $errors["filter.$key"] = $invalid->getMessage();
            }
        }

        $sort = $list->sort ?? $this->defaultSort;
        if ($sort !== null) {
            $descending = str_starts_with($sort, '-');
            $key = $descending ? substr($sort, 1) : $sort;
            $column = $this->column($key);
            if ($column?->isSortable()) {
                $column->sort($query, $descending, $user);
            } else {
                $errors['sort'] = "Can't sort by `$key`.";
            }
        }
        // The key last, so rows with equal sort values keep their page across requests.
        $queries->orderByKey($query);

        foreach ($this->columns as $column) {
            $column->relationship()?->eagerLoad($query, $user);
        }
        if ($this->query !== null) {
            ($this->query)($query, $values);
        }

        if ($errors) {
            throw ValidationError::withMessages($errors);
        }

        return $query;
    }

    /**
     * `{ "price": { "sum": 1234, "avg": 61.7 } }` over every row `query` matches, not just one page.
     *
     * ponytail: one query per summary; select all aggregates in one query if tables grow many.
     */
    public function summaries(object $query): object
    {
        $query = Backend::queries()->unordered($query);
        $all = [];
        foreach ($this->columns as $column) {
            foreach ($column->summaries() as $summary) {
                $all[$column->key][$summary->value] = $summary->compute($query, $column->key);
            }
        }

        // An object even when empty: the protocol's `summaries` is a map.
        return (object) $all;
    }

    /**
     * A list row: its `values` for the table's columns, related titles and computed values included,
     * and the columns' text for them (`display`, absent without any). `attributes`: the record's
     * values as its source reads them, so a model's hidden columns never leak; `titles`: what
     * `titles` gives for the list the row is of; `user`: who gets the links to other records (`link`), none without.
     */
    public function row(object $record, array $attributes, array $titles = [], ?object $user = null): array
    {
        $row = [];
        $display = [];
        $urls = [];
        $links = [];
        foreach ($this->columns as $column) {
            $relationship = $column->relationship();
            $found = $relationship?->isReference() ? $titles[$column->key][(string) ($attributes[$column->key] ?? '')] ?? null : null;
            if ($column->isComputed()) {
                $row[$column->key] = $column->compute($record);
            } elseif ($column->morphTo()) {
                $row[$column->key] = $column->morphTo()->title($attributes, $titles[$column->key] ?? []);
            } elseif ($relationship?->isReference()) {
                $row[$column->key] = $found['title'] ?? null;
            } elseif ($relationship) {
                $row[$column->key] = $relationship->title($record);
            } elseif (array_key_exists($column->key, $attributes)) {
                $row[$column->key] = $column->present($attributes[$column->key]);
            } else {
                continue;
            }
            $text = $column->displayOf($row[$column->key], $record);
            if ($text !== null) {
                $display[$column->key] = $text;
            }
            $url = $column->urlOf($record);
            if ($url !== null) {
                $urls[$column->key] = $url;
            }
            $link = $user === null ? null : $column->linkOf($record, $found['record'] ?? null, $user);
            if ($link !== null) {
                $links[$column->key] = $link;
            }
        }

        return ['values' => $row, ...array_filter(['display' => $display, 'urls' => $urls, 'links' => $links])];
    }

    /**
     * The titles the columns that show another resource's records show for `rows` (their `attributes`), by column:
     * `Column::to`'s by key, with the records (`Relationship::found`), and a morph's (`Morph::titles`). One
     * `findMany` per column, or per type of a morph, for the whole list.
     *
     * @param  list<array>  $rows
     * @return array<string, array>
     */
    public function titles(array $rows, object $user): array
    {
        $titles = [];
        foreach ($this->columns as $column) {
            if ($column->morphTo()) {
                $titles[$column->key] = $column->morphTo()->titles($rows, $user);
            }
            $relationship = $column->relationship();
            if ($relationship?->isReference()) {
                $keys = array_map('strval', array_filter(array_column($rows, $column->key), fn ($key) => $key !== null));
                $titles[$column->key] = $relationship->found(array_values(array_unique($keys)), $user);
            }
        }

        return $titles;
    }

    /** One record's value in column `key`, as its list row has it: the related record loaded for it alone. */
    public function value(string $key, object $record, array $attributes, object $user): mixed
    {
        $column = $this->column($key);
        $relationship = $column?->relationship();
        if ($column === null) {
            return null;
        }
        if ($column->isComputed()) {
            return $column->compute($record);
        }
        if ($column->morphTo()) {
            return $column->morphTo()->title($attributes, $column->morphTo()->titles([$attributes], $user));
        }
        if ($relationship?->isReference()) {
            $related = $attributes[$key] ?? null;

            return $related === null ? null : $relationship->titles([(string) $related], $user)[(string) $related] ?? null;
        }
        if ($relationship) {
            $relationship->load($record, $user);

            return $relationship->title($record);
        }

        return $column->present($attributes[$key] ?? null);
    }

    /** The relationship filter `key`, whose options the client may fetch. */
    public function relationship(string $key): ?SelectFilter
    {
        $filter = $this->filter($key);

        return $filter instanceof SelectFilter && $filter->getRelationship() ? $filter : null;
    }

    /** `filters` with each required filter the client left blank or out set to its `default`. */
    private function withDefaults(array $filters): array
    {
        foreach ($this->filters as $filter) {
            $value = $filters[$filter->key] ?? null;
            $blank = is_array($value) ? array_filter($value, fn ($part) => $part !== null && $part !== '') === [] : $value === null;
            if ($filter->isRequired() && $blank) {
                $filters[$filter->key] = $filter->defaultValue();
            }
        }

        return $filters;
    }

    /**
     * `filters` with those that depend on others last, so their parents' errors are known by then.
     *
     * ponytail: one level; a chain of dependent filters needs a topological order.
     */
    private function parentsFirst(array $filters): array
    {
        $dependent = fn ($key) => ($this->filter((string) $key)?->dependencies() ?? []) !== [];

        return [...array_filter($filters, fn ($key) => ! $dependent($key), ARRAY_FILTER_USE_KEY), ...array_filter($filters, $dependent, ARRAY_FILTER_USE_KEY)];
    }

    /**
     * The startup check: `depends_on` names filters of this table, with no cycle, a column's
     * `filter` is one of them, a column's `edit` is a field of `form`, and only the app's own queries reach a
     * computed column. `where` names the table in the message. Without a `model` (a custom source), nothing
     * may need a model's query: a filter's own `query`, a relationship filter or column.
     */
    public function validate(string $where, Form $form, bool $model = true): void
    {
        $fields = array_map(fn (Field $field) => $field->key, $form->fields());
        if ($this->defaultSort !== null && ! $this->column(ltrim($this->defaultSort, '-'))?->isSortable()) {
            throw new LogicException("{$where}: `defaultSort` names `".ltrim($this->defaultSort, '-').'`, which is no sortable column.');
        }
        if ($this->perPageOptions !== null) {
            Backend::pageSizes($this->perPage ?? Backend::tablesSetting()['per_page'], $this->perPageOptions, $where);
        }
        $graph = [];
        foreach ($this->filters as $filter) {
            $filter->validate($where);
            if ($filter->isRequired() && $filter->defaultValue() === null) {
                throw new LogicException("{$where} filter `{$filter->key}`: a required filter needs a `default`, which the list takes without a value.");
            }
            $needsModel = $filter->hasQuery() || $filter instanceof TrashedFilter || ($filter instanceof SelectFilter && $filter->getRelationship() !== null);
            if (! $model && $needsModel) {
                throw new LogicException("{$where} filter `{$filter->key}`: a custom source gets the filter's value in its list query; `query`, `relationship` and the trashed filter narrow a model's query only.");
            }
            if ($this->column($filter->key)?->isComputed() && ! $filter->hasQuery()) {
                throw new LogicException("{$where} filter `{$filter->key}`: a computed column is filtered only by the filter's own `query`.");
            }
            $graph[$filter->key] = $filter->dependencies();
        }
        Dependencies::validate($graph, $where, 'filter');
        foreach ($this->columns as $column) {
            $relationship = $column->relationship();
            $relationship?->validate("{$where} column `{$column->key}`");
            if (! $model && $relationship !== null && ! $relationship->isReference()) {
                throw new LogicException("{$where} column `{$column->key}`: a custom source's column shows another resource's record with `to()`, not a model's relationship.");
            }
            // A computed value has no column in the database: only the app's own query can sort by it.
            $queried = ($column->isSortable() && ! $column->sortsByQuery()) || $column->isSearchable() || $column->summaries() !== [];
            $column->morphTo()?->validate("{$where} column `{$column->key}`");
            $column->validateLink("{$where} column `{$column->key}`");
            if (($column->isComputed() || $column->morphTo()) && $queried) {
                throw new LogicException("{$where} column `{$column->key}`: a computed column sorts only by its own query, and can't be searched or summarized.");
            }
            if ($column instanceof ImageColumn) {
                if ($relationship !== null || $column->morphTo() || (! $model && ! $column->isComputed())) {
                    throw new LogicException("{$where} column `{$column->key}`: an image is a file of the record's own column; give another's path with `computed()`.");
                }
                if ($column->findsItsFile() && $form->file($column->key) !== null) {
                    throw new LogicException("{$where} column `{$column->key}`: the form's file field has this key and serves its own file; `computed()` and `disk()` need another key.");
                }
            }
            $key = $column->getFilter();
            if ($key !== null && $this->filter($key) === null) {
                throw new LogicException("{$where} column `{$column->key}`: no filter `{$key}` to show.");
            }
            $field = $column->getEdit();
            if ($field !== null && ! in_array($field, $fields, true)) {
                throw new LogicException("{$where} column `{$column->key}`: edit names unknown field `{$field}`.");
            }
            if ($field !== null && $form->field($field)?->isCreateOnly()) {
                throw new LogicException("{$where} column `{$column->key}`: field `{$field}` is set on create only, so a cell can't edit it.");
            }
        }
    }

    /** Whether the list searches: some column is searchable. Pickers search it even without a search box. */
    public function isSearchable(): bool
    {
        return $this->search !== null || $this->searchColumns() !== [];
    }

    /** Whether the table shows a search box and its resource gives global search hits. */
    public function hasSearchBox(): bool
    {
        return $this->searchable && $this->isSearchable();
    }

    /** @return list<Column> */
    private function searchColumns(): array
    {
        return array_values(array_filter($this->columns, fn (Column $column) => $column->isSearchable()));
    }

    /** @return list<string> every column's key, whoever sees it */
    public function columnKeys(): array
    {
        return array_map(fn (Column $column) => $column->key, $this->columns);
    }

    /** @return list<string> every filter's key, whoever sees it */
    public function filterKeys(): array
    {
        return array_map(fn (Filter $filter) => $filter->key, $this->filters);
    }

    /** The column `key` in the full definition, whoever sees it. */
    public function column(string $key): ?Column
    {
        foreach ($this->columns as $column) {
            if ($column->key === $key) {
                return $column;
            }
        }

        return null;
    }

    /**
     * The chips' words for the sent filter values, by filter key, from filters with `display`.
     *
     * @return array<string, string>
     */
    public function chips(array $filters): array
    {
        $chips = [];
        foreach ($this->filters as $filter) {
            $chip = $filter->chip($filters[$filter->key] ?? null);
            if ($chip !== null) {
                $chips[$filter->key] = $chip;
            }
        }

        return $chips;
    }

    /** The filter called `key` in the full definition, whoever sees it. */
    public function filter(string $key): ?Filter
    {
        foreach ($this->filters as $filter) {
            if ($filter->key === $key) {
                return $filter;
            }
        }

        return null;
    }
}
