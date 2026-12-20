<?php

namespace Kabinet;

use Closure;
use Kabinet\Form\Form;
use Kabinet\Form\Password;
use Kabinet\Http\HttpError;
use Kabinet\Infolist\Infolist;
use Kabinet\Metric\Metric;
use Kabinet\Source\Deletes;
use Kabinet\Source\Finds;
use Kabinet\Source\Lists;
use Kabinet\Source\ModelSource;
use Kabinet\Source\Page;
use Kabinet\Source\Writes;
use Kabinet\Table\ListQuery;
use Kabinet\Table\Table;
use Kabinet\Validation\ValidationError;
use LogicException;

/**
 * A model exposed in the panel, or any other data through a source of its own (`source`). This is
 * all an app writes per entity.
 *
 * Abilities come from the policy (`Ports\Access`): `viewAny` and `create` on the resource, `update`
 * and `delete` on one record, and `restore` and `forceDelete` on a deleted one. A model's policy
 * decides per record; a custom source's resource has its policy by the resource class (`subject`),
 * and its source checks single records itself. Records and queries are the framework's own objects,
 * or a custom source's DTOs.
 */
abstract class Resource
{
    /** The model's class, such as an ORM entity. Empty for a resource with its own `source`. */
    public const MODEL = '';

    public const NAME = '';

    public const LABEL = '';

    /** The screen's heading and browser tab, when not the menu's `LABEL`. */
    public const TITLE = null;

    /** The menu groups it sits in, outermost first, by label: `['Inventory', 'Partners']`. Empty: at the top. */
    public const GROUP = [];

    /** Its icon in the menu: a name in the frontend's icon registry, such as Lucide's `package`. */
    public const ICON = null;

    /** Its place in the menu among its siblings: lower first, equal ones in registration order. */
    public const SORT = 0;

    /**
     * `false`: no menu entry made from the resources (`Kabinet::menuFor`), such as for records only a relation manager
     * lists. It stays registered: its pages and endpoints answer as before.
     */
    public const MENU = true;

    /**
     * `true`: nobody creates or updates its records, whatever the policy says (`allows`): no create or edit
     * form, and those endpoints answer 403. Viewing, deleting and actions still go by the policy.
     */
    public const READONLY = false;

    /** The menu's label: `LABEL` unless overridden, as to translate it (a constant can't call `trans()`). */
    public static function label(): string
    {
        return static::LABEL;
    }

    /** @return list<string> the menu groups: `GROUP` unless overridden, as `label()` */
    public static function group(): array
    {
        return static::GROUP;
    }

    /** The screen's heading: `TITLE` unless overridden, as `label()` */
    public static function heading(): ?string
    {
        return static::TITLE;
    }

    /**
     * The list columns a global search hit shows as its `title` and `subtitle`. Without a title, or with
     * one the user may not see, the resource stays out of global search; a hidden or null subtitle is left out.
     */
    public const SEARCH_TITLE = null;

    public const SEARCH_SUBTITLE = null;

    /** How create and edit open: `page`, `modal` or `drawer`. The resource picks, users don't switch. */
    public const FORM_MODE = 'page';

    /** How the view page opens, when not as `FORM_MODE` (null): a page whose "Edit" opens a drawer over it, say. */
    public const VIEW_MODE = null;

    /** The create and edit form. None by default: a resource whose source doesn't write needs none. */
    public function form(): Form
    {
        return Form::make([]);
    }

    abstract public function table(): Table;

    /** What other modules add (`Kabinet::extend`); set when the resource is registered. */
    private ?Extension $extension = null;

    /** @internal `Kabinet::resource` hands the resource what modules add to it, now and later. */
    public function extendWith(Extension $extension): void
    {
        $this->extension = $extension;
    }

    /** The form with what modules add: where `form` put them (`extensionFields`), else last. */
    public function extendedForm(): Form
    {
        $this->extension?->wasPlaced('fields');
        $form = $this->form();

        return $this->extension === null || $this->extension->wasPlaced('fields')
            ? $form
            : $form->with($this->extension->take('fields'));
    }

    /** The form `record` is read and edited by: with the fields it adds itself (`Form::forRecord`). A new one's is `extendedForm`. */
    public function formOf(object $record): Form
    {
        return $this->extendedForm()->of($record);
    }

    /** The table with what modules add: where `table` put them (`extensionColumns`, `extensionFilters`), else last. */
    public function extendedTable(): Table
    {
        if ($this->extension === null) {
            return $this->table();
        }
        $this->extension->wasPlaced('columns');
        $this->extension->wasPlaced('filters');
        $table = $this->table();
        $this->extension->wasPlaced('columns') || $table->columns($this->extension->take('columns'));
        $this->extension->wasPlaced('filters') || $table->filters($this->extension->take('filters'));

        return $table;
    }

    /** @return list<\Kabinet\Form\Field> the fields modules add, for `form` to place: `Form::make([..., ...$this->extensionFields()])` */
    protected function extensionFields(): array
    {
        return $this->extension?->take('fields') ?? [];
    }

    /** @return list<\Kabinet\Table\Column> the columns modules add, for `table` to place */
    protected function extensionColumns(): array
    {
        return $this->extension?->take('columns') ?? [];
    }

    /** @return list<array> the tabs modules add to `name`, for `pages` to place: `Block::tabs([$a, ...$this->extensionTabs('client'), $b])` */
    protected function extensionTabs(string $name): array
    {
        return $this->extension?->tabsOf($name) ?? [];
    }

    /** @return list<\Kabinet\Table\Filter> the filters modules add, for `table` to place */
    protected function extensionFilters(): array
    {
        return $this->extension?->take('filters') ?? [];
    }

    /** Fails the boot when something a module adds clashes with the resource's own or another module's. */
    public function checkExtensions(string $where): void
    {
        if ($this->extension === null) {
            return;
        }
        $table = $this->extendedTable();
        $this->extension->checkClashes("{$where} form field", 'fields', array_map(fn ($field) => $field->key, $this->extendedForm()->fields()));
        $this->extension->checkClashes("{$where} column", 'columns', $table->columnKeys());
        $this->extension->checkClashes("{$where} filter", 'filters', $table->filterKeys());
        $this->extension->checkClashes("{$where} action", 'actions', array_map(fn (Action $action) => $action->name, $this->allActions()));
        $relations = array_map(
            fn (array $blocks) => array_column(array_column(array_filter(Block::leaves($blocks), fn (array $block) => isset($block['relation'])), 'relation'), 'name'),
            $this->extendedPages(),
        );
        $this->extension->checkBlockClashes($where, $relations);
    }

    /** `pages` with the blocks modules add at the end of theirs. */
    public function extendedPages(): array
    {
        return ($this->extension ?? new Extension)->onPages('Resource `'.static::NAME.'`', fn () => [
            ...$this->pages(),
            ...array_map(fn (RecordPage $page) => $page->blocks, $this->recordPagesByName()),
        ]);
    }

    /**
     * The record's pages besides view and edit (`RecordPage`), such as
     * `[RecordPage::make('finance', 'Finances', [Block::infolist(self::NAME), Block::relation(…)])]`.
     *
     * @return list<RecordPage>
     */
    public function recordPages(): array
    {
        return [];
    }

    /** @return array<string, RecordPage> */
    public function recordPagesByName(): array
    {
        $pages = [];
        foreach ($this->recordPages() as $page) {
            isset($pages[$page->name]) && throw new LogicException('Resource `'.static::NAME."`: record page `{$page->name}` is there twice.");
            $pages[$page->name] = $page;
        }

        return $pages;
    }

    /** The startup check of where a click goes (`Table::opens`, `Presentation::link`): a screen a record has. */
    public function checkOpens(string $where, ?string $opens): void
    {
        $opens === null || $opens === 'edit' || ($opens === 'view' ? $this->infolist() !== null : isset($this->recordPagesByName()[$opens]))
            || throw new LogicException("{$where}: `opens` names `{$opens}`, but resource `".static::NAME.'` has no such page: `edit`, `view` with an infolist, or a record page.');
    }

    /**
     * Where the records come from and go to. A model's by default (`ModelSource`); a custom one
     * implements what the resource can do: `Lists` (the table), `Finds` (keys: open, select),
     * `Writes` (create, update), `Deletes`. What it doesn't implement the resource can't do.
     */
    public function source(): Lists
    {
        return new ModelSource($this);
    }

    /** Whether the records are the model's (`ModelSource`): only then do queries, scopes, the trash and actions apply. */
    public function hasModel(): bool
    {
        return $this->source() instanceof ModelSource;
    }

    /** What the policy is asked about: the model's class, or this resource's own class for a custom source. */
    public function subject(): string
    {
        return static::MODEL !== '' ? static::MODEL : static::class;
    }

    /**
     * Whether `user` may do `ability`, on `record` when given. A model's record goes to its policy; a
     * custom source's are asked about by the resource (`subject`): the source checks single records.
     */
    public function allows(object $user, string $ability, ?object $record = null): bool
    {
        return ! $this->refuses($ability) && Backend::access()->allows($user, $ability, $record !== null && $this->hasModel() ? $record : $this->subject());
    }

    /** Null when `user` may do `ability` on `record`; otherwise the policy's reason, or `Forbidden`. */
    public function denial(object $user, string $ability, object $record): ?string
    {
        if ($this->refuses($ability)) {
            return 'Forbidden';
        }
        if ($this->hasModel()) {
            return Backend::access()->denial($user, $ability, $record);
        }

        return $this->allows($user, $ability) ? null : 'Forbidden';
    }

    /** Whether the resource itself refuses `ability`, whoever asks: a read-only one (`READONLY`) creates and updates nothing. */
    private function refuses(string $ability): bool
    {
        return static::READONLY && in_array($ability, ['create', 'update'], true);
    }

    /** Whether `user` may create records: the source writes and the policy allows it. */
    public function creatable(object $user): bool
    {
        return $this->source() instanceof Writes && $this->allows($user, 'create');
    }

    /** The view page's entries; null: the resource has no view page, a record opens in its form. */
    public function infolist(): ?Infolist
    {
        return null;
    }

    /** The entries `user` may see, or null without a view page. */
    public function infolistFor(object $user): ?Infolist
    {
        return $this->infolist()?->for($user, $this->extendedForm(), $this->extendedTable());
    }

    /** Whether `user` may open the resource at all: its menu entry and every endpoint. Fails closed without `viewAny`. */
    public function viewableBy(object $user): bool
    {
        return $this->allows($user, 'viewAny');
    }

    /**
     * The policy as a query condition (concept §16.2): the records `user` may view. The panel
     * applies it to every read, so no endpoint, filter or summary can forget it.
     * By default the model policy's (`Scope`), as for related models.
     */
    public function scope(object $user, object $query): object
    {
        return Scope::of($user, $query);
    }

    /** The base query. */
    public function query(): object
    {
        return Backend::queries()->query(static::MODEL);
    }

    /**
     * A record deleted for good takes its files along once the deletion commits, by whatever path it
     * went (the delete endpoint, a bulk action, an app's handler); the trash keeps them. Called once,
     * when the panel registers the resource.
     */
    public function deletesFiles(): void
    {
        if (! $this->hasModel()) {
            return;
        }
        Backend::records()->onPurge(static::MODEL, function (object $record) {
            $files = $this->formOf($record)->files($record);
            $files === [] || Backend::records()->afterCommit(function () use ($files) {
                foreach ($files as [$disk, $path]) {
                    $disk->delete([$path]);
                }
            });
        });
    }

    /** Whether deleting puts records in the trash: only a model's can. */
    public function softDeletes(): bool
    {
        return $this->hasModel() && Backend::records()->softDeletes(static::MODEL);
    }

    /**
     * The rows `user` sees for the client's list query `list`, from the source: a page, or every row of
     * a table without pages (more than `Page::LIMIT` is a 422). A bad sort or filter is a 422 too. A
     * model's table checks the query as it narrows it (`Table::apply`); any other source gets it
     * checked (`Table::resolve`).
     */
    public function list(object $user, ListQuery $list): Page
    {
        $source = $this->source();
        $table = $this->extendedTable()->for($user);
        $page = $source->list(match (true) {
            $source instanceof ModelSource => $table->paging($list),
            $list->resolved => $list,
            default => $table->resolve($list, $user),
        }, $user);
        // A plain row as an object, as a computed column's or a display's closure takes a record.
        $records = array_map(fn (object|array $record) => is_array($record) ? (object) $record : $record, [...$page->records]);
        if (! $table->isPaginated() && count($records) > Page::LIMIT) {
            throw ValidationError::withMessages(['list' => 'Too many rows to show at once: at most '.Page::LIMIT.'. Narrow the list.']);
        }

        return new Page($records, $page->total ?? count($records), $page->summaries);
    }

    /**
     * The list rows of `records` (`Table::row`), from one call per referenced resource for all of them.
     *
     * @param  list<object>  $records
     * @return list<array{values: array, display?: array}>
     */
    public function rows(Table $table, array $records, object $user): array
    {
        $attributes = array_map($this->values(...), $records);
        $titles = $table->titles($attributes, $user);

        return array_map(fn (object $record, array $values) => $table->row($record, $values, $titles, $user), $records, $attributes);
    }

    /** The record's key: only a source that `Finds` has keys. */
    public function key(object $record): string
    {
        $source = $this->source();

        return $source instanceof Finds ? $source->key($record) : throw new LogicException('Resource `'.static::NAME.'`: its source has no keys (`Finds`).');
    }

    /**
     * The record's values as its source reads them: a model's as the client may get them, a DTO's from
     * its source (`Finds::values`), or from a list without keys the row's or DTO's public properties.
     */
    public function values(object $record): array
    {
        $source = $this->source();
        $values = $source instanceof Finds ? $source->values($record) : get_object_vars($record);
        foreach ($this->jsonKeys() as $key) {
            $values[$key] = JsonKey::read($values, $key);
        }

        return $values;
    }

    /** `values`, with a model's form fields of its to-one related records (`relation.column`) too. */
    public function attributes(object $record): array
    {
        $form = $this->formOf($record);
        $values = $this->hasModel() ? [...$this->values($record), ...$form->relatedValues($record)] : $this->values($record);

        return [...$values, ...$form->valuesBy($record)];
    }

    /** @var list<string>|null the keys of fields and columns inside a JSON column (`options->sip`), once per resource */
    private ?array $jsonKeys = null;

    /** @return list<string> */
    private function jsonKeys(): array
    {
        return $this->jsonKeys ??= array_values(array_unique(array_filter(
            [...array_map(fn ($field) => $field->key, $this->extendedForm()->fields()), ...$this->extendedTable()->columnKeys()],
            JsonKey::is(...),
        )));
    }

    /** The record's `version` (`Version`): of the stored row for a model, of its values for a custom source. */
    public function version(object $record): string
    {
        return $this->hasModel() ? Version::of($record) : Version::ofValues($this->values($record));
    }

    /** Whether the record is in the trash: only a model's can be. */
    public function trashed(object $record): bool
    {
        return $this->hasModel() && Trash::holds($record);
    }

    /**
     * The live records `user` may see as their list shows them for `list`: searched, filtered and in
     * its order, all pages. A bad sort or filter is a 422, as on the list. Without a model there's no
     * query: `list` checked and parsed, as a custom source's `list` gets it, for `list()` to read a page at a time
     * (a standalone action's records).
     */
    public function listed(object $user, ListQuery $list): object
    {
        if (! $this->hasModel()) {
            return $this->extendedTable()->for($user)->resolve($list, $user);
        }
        $query = $this->scope($user, $this->query());
        if ($list->parent !== null) {
            $query = Backend::relations()->within($query, $list->parent, $list->relation);
        }

        return $this->extendedTable()->for($user)->apply($query, $list, $user);
    }

    /**
     * The first `limit` records the list's own search for `term` finds for `user`, in its default order,
     * as global search hits (`{ id, title, subtitle? }`). None for a table without search or a title the user sees.
     *
     * @return list<array{id: string, title: string, subtitle?: string}>
     */
    public function search(object $user, string $term, int $limit = 5): array
    {
        $table = $this->extendedTable()->for($user);
        $keyed = $this->source() instanceof Finds;
        if (! $keyed || ! $table->hasSearchBox() || static::SEARCH_TITLE === null || $table->column(static::SEARCH_TITLE) === null) {
            return [];
        }
        // A model's first records without counting them all, as a page would.
        $records = $this->hasModel()
            ? Backend::queries()->take($this->listed($user, new ListQuery(search: $term)), $limit)
            : array_slice($this->list($user, new ListQuery(perPage: $limit, search: $term))->records, 0, $limit);
        $rows = $this->rows($table, $records, $user);

        return array_map(function (object $record, array $row) use ($table, $user) {
            $values = $row['values'];
            $subtitle = static::SEARCH_SUBTITLE === null ? null : $values[static::SEARCH_SUBTITLE] ?? null;

            return [
                'id' => $this->key($record),
                'title' => $this->title($user, $record, $values, $table),
                ...($subtitle === null ? [] : ['subtitle' => (string) $subtitle]),
            ];
        }, $records, $rows);
    }

    /**
     * The record's title as its global search hit shows it (`SEARCH_TITLE`), for every record envelope;
     * null without a title column `user` sees. `row`: the record's list row values, and `table` the
     * user's table (`Table::for`), when the caller has them: a list builds them once, not per row.
     */
    public function title(object $user, object $record, ?array $row = null, ?Table $table = null): ?string
    {
        $table ??= $this->extendedTable()->for($user);
        if (static::SEARCH_TITLE === null || $table->column(static::SEARCH_TITLE) === null) {
            return null;
        }

        return (string) ($row === null ? $table->value(static::SEARCH_TITLE, $record, $this->values($record), $user) : $row[static::SEARCH_TITLE] ?? '');
    }

    /**
     * The record actions `user` may run on `record` now, by name, in the resource's order (`Action::runsOn`):
     * a record's `can.actions`. Null for a resource without record actions.
     *
     * @return list<string>|null
     */
    public function actionsOn(object $user, object $record): ?array
    {
        $actions = array_filter($this->allActions(), fn (Action $action) => $action->target === Action::RECORD);
        if ($actions === []) {
            return null;
        }

        return array_values(array_map(
            fn (Action $action) => $action->name,
            array_filter($actions, fn (Action $action) => $action->runsOn($user, $record)),
        ));
    }

    /**
     * The labels of record actions `names` that word themselves by the record (`Action::label`), by name.
     *
     * @param  list<string>  $names
     * @return array<string, string>
     */
    public function actionLabelsOn(object $record, array $names): array
    {
        $labels = [];
        foreach ($this->allActions() as $action) {
            if (in_array($action->name, $names, true) && ($label = $action->labelFor($record)) !== null) {
                $labels[$action->name] = $label;
            }
        }

        return $labels;
    }

    /** A record to create for `user`, with what the server sets itself (`presets`). */
    public function newRecord(object $user): object
    {
        $record = Backend::records()->make(static::MODEL);
        Backend::records()->fill($record, array_map(fn (Closure $value) => $value($user), $this->presets()));

        return $record;
    }

    /**
     * The record `key` names among those `user` may see, or null. `lock`: its row is locked
     * (`FOR UPDATE`) until the transaction ends, so its version can't change between check and write.
     */
    public function find(object $user, string $key, bool $lock = false): ?object
    {
        $source = $this->source();

        return match (true) {
            $source instanceof ModelSource => $source->find($key, $user, $lock),
            $source instanceof Finds => $source->find($key, $user),
            default => null,
        };
    }

    /**
     * The records among `keys` that `user` may see, in any order: one call to the source.
     *
     * @param  list<string>  $keys
     * @return list<object>
     */
    public function findMany(object $user, array $keys): array
    {
        $source = $this->source();

        return $source instanceof Finds ? $source->findMany($keys, $user) : [];
    }

    /**
     * Creates a record from `user`'s `input`, through their form (`Form::create`), and tells the
     * listeners (`RecordChanged`). Call it inside a transaction, as every write below.
     */
    public function create(object $user, array $input, ?object $parent = null, ?string $relation = null): object
    {
        $source = $this->writer();
        $form = $this->extendedForm()->for($user);
        $joined = $parent === null ? [] : Backend::relations()->joining($parent, $relation);
        [$values, $links] = $form->withoutLinks($form->toCreate($input, $this->hasModel() ? $this->newRecord($user) : null, $user, $joined));
        $record = $source->create($values, $user);
        if ($parent !== null && Backend::relations()->many($parent::class, $relation)['links']) {
            Backend::relations()->attach($parent, $relation, [$record]);
        }
        $form->link($record, $links, $user);
        $this->changed($user, $record, Change::Created, null, $this->snapshot($record));

        return $record;
    }

    /**
     * Updates `record` from `user`'s `input` (`Form::toUpdate`), and returns it read back as stored: a
     * model in place, a custom source's record found again.
     */
    public function update(object $user, object $record, array $input): object
    {
        $source = $this->writer();
        $before = $this->snapshot($record);
        $fields = $this->formOf($record);
        $form = $fields->for($user);
        [$written, $links] = $form->withoutLinks($form->toUpdate($input, $this->hasModel() ? $record : $this->values($record), $user));
        $source->update($record, $written, $user);
        $form->link($record, $links, $user);
        if (! $this->hasModel()) {
            $record = $this->find($user, $this->key($record)) ?? $record;
        }
        $after = $this->snapshot($record);
        // A password reads as null before and after: the change is told by a marker, never by its value.
        foreach ($fields->fields() as $field) {
            if ($field instanceof Password && array_key_exists($field->key, $written)) {
                $after[$field->key] = Password::CHANGED;
            }
        }
        $this->changed($user, $record, Change::Updated, $before, $after);

        return $record;
    }

    /** Deletes `record`: into the trash, or for good with `force` (a model's that soft-deletes). */
    public function delete(object $user, object $record, bool $force): void
    {
        $source = $this->source();
        $source instanceof Deletes || throw new HttpError(405);
        $before = $this->snapshot($record);
        $force ? Backend::records()->delete($record, force: true) : $source->delete($record, $user);
        $this->changed($user, $record, Change::Deleted, $before, null);
    }

    /** The source, which must write: a resource whose source doesn't has no create or update route (405). */
    private function writer(): Writes
    {
        $source = $this->source();

        return $source instanceof Writes ? $source : throw new HttpError(405);
    }

    /** Takes `record` out of the trash, read back as stored. */
    public function restore(object $user, object $record): void
    {
        $before = $this->snapshot($record);
        Backend::records()->restore($record);
        Backend::records()->refresh($record);
        $this->changed($user, $record, Change::Restored, $before, $this->snapshot($record));
    }

    /**
     * Tells the listeners what action `action` did to `record`, read again from the table: the
     * handler may have written in SQL. Gone or put in the trash, it was deleted; out of the trash,
     * restored; otherwise changed, if anything changed. `before`: the record before the handler.
     */
    public function acted(object $user, object $record, string $action, array $before, bool $wasTrashed): void
    {
        $now = Backend::records()->fresh($record);
        $type = match (true) {
            $now === null || (! $wasTrashed && Trash::holds($now)) => Change::Deleted,
            $wasTrashed && ! Trash::holds($now) => Change::Restored,
            default => Change::Action,
        };
        $after = $type === Change::Deleted ? null : $this->snapshot($now);
        $this->changed($user, $record, $type, $before, $after, $action);
    }

    /** The record as `RecordChanged` carries it: every form field, whoever's change it was. */
    public function snapshot(object $record): array
    {
        return $this->formOf($record)->valuesOf($this->attributes($record));
    }

    /** An update or action that changed none of the form's fields isn't a change. */
    private function changed(object $user, object $record, Change $type, ?array $before, ?array $after, ?string $action = null): void
    {
        if (in_array($type, [Change::Updated, Change::Action], true) && $before === $after) {
            return;
        }
        Backend::events()->dispatch(new RecordChanged(static::NAME, $this->key($record), $type, $before, $after, $user, $action));
    }

    /**
     * Commands on one record, on selected records or on none (concept §10). Each runs only for users it
     * authorizes, and only on records they may see (and for one record or a selection, update).
     *
     * @return list<Action>
     */
    public function actions(): array
    {
        return [];
    }

    /**
     * Numbers over the records a user may see, for `metric` blocks of any page (`Block::metric`). Their
     * names are the panel's: `…/metrics/{name}`.
     *
     * @return list<Metric>
     */
    public function metrics(): array
    {
        return [];
    }

    /**
     * Who may delete selected records at once, and for a soft-deleting resource restore and purge
     * them: the built-in bulk actions. Null: there are none (one record still goes by its policy).
     *
     * @return (Closure(object): bool)|null
     */
    public function bulkDeletes(): ?Closure
    {
        return null;
    }

    /**
     * The app's actions, then the built-in ones. A plugin's actions go last: override as
     * `[...parent::allActions(), …]`.
     *
     * @return list<Action>
     */
    public function allActions(): array
    {
        $deletes = $this->bulkDeletes();

        return [
            ...$this->actions(),
            ...($this->extension?->take('actions') ?? []),
            ...($deletes === null ? [] : Action::deleting(strtolower(static::label()), $this->softDeletes(), $deletes)),
        ];
    }

    /** @return list<Action> the actions `user` may run: those their schema lists */
    public function actionsFor(object $user): array
    {
        return array_values(array_filter($this->allActions(), fn (Action $action) => $this->mayRun($user, $action)));
    }

    /** `authorize`, and for a standalone action, which has no record to check its ability on, the ability on the model. */
    private function mayRun(object $user, Action $action): bool
    {
        return $action->allows($user)
            && ($action->target !== Action::STANDALONE || $this->allows($user, $action->getAbility()));
    }

    /**
     * The resource's own screens as pages of blocks (`Block`), filtered per user like any page.
     * Override to add to them, such as `[...parent::pages(), 'edit' => […]]`.
     *
     * @return array{index: list<array>, create: list<array>, view?: list<array>, edit: list<array>}
     */
    public function pages(): array
    {
        $view = $this->infolist() === null ? [] : ['view' => [Block::infolist(static::NAME)]];

        return [
            'index' => [Block::table(static::NAME)],
            'create' => [Block::form(static::NAME)],
            ...$view,
            'edit' => [Block::form(static::NAME)],
        ];
    }

    /**
     * The action called `name`, if `user` may run it. One of another kind than `targets` is "not found":
     * its route doesn't exist. One the user may not run is forbidden as a whole, before any input or
     * record is read.
     *
     * @param  list<string>  $targets
     */
    public function action(string $name, array $targets, object $user): Action
    {
        $matching = array_filter($this->allActions(), fn (Action $action) => $action->name === $name && in_array($action->target, $targets, true));
        $action = reset($matching) ?: throw new HttpError(404);
        $this->mayRun($user, $action) || throw new HttpError(403);

        return $action;
    }

    /**
     * Columns the server sets on create from the user (tenant, author), never from input.
     *
     * @return array<string, Closure(object): mixed>
     */
    public function presets(): array
    {
        return [];
    }
}
