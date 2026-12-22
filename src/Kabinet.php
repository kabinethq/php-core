<?php

namespace Kabinet;

use Closure;
use Kabinet\Form\RichEditor;
use Kabinet\Http\HttpError;
use Kabinet\Http\Request;
use Kabinet\Http\Response;
use Kabinet\Metric\Metric;
use Kabinet\Table\ListQuery;
use LogicException;

/** A registry of resources and pages, which the adapter serves over the panel's JSON API (`Http\Api`). */
final class Kabinet
{
    /** @var array<string, \Kabinet\Resource> by name, in registration order: the menu's */
    private array $resources = [];

    /** @var array<string, Page> by name, in registration order */
    private array $pages = [];

    /** @var array<string, array{\Kabinet\Resource, Metric}> every resource's metrics by name, with their resource */
    private array $metrics = [];

    /**
     * @var array<string, array<string, array{resource: string, links: bool, foreign_key: ?string, keys: list<string>, pivot: ?Form\Form}>> the
     * to-many relations the resources' view and edit pages list (`Block::relation`), by resource and relation name
     */
    private array $relations = [];

    /** Whether `validate` has seen every registration: a plugin may add a resource after the app's own call. */
    private bool $validated = false;

    /** @var array<string, Closure(Request, string, string): Response> what plugins serve under a record (`recordRoute`), by name */
    private array $recordRoutes = [];

    /** @var array<string, Closure(Request, string): Response> what plugins serve under a resource (`resourceRoute`), by method and name */
    private array $resourceRoutes = [];

    /** @var list<Closure(\Kabinet\Resource, object): array> keys plugins add to resource schemas */
    private array $schemaExtras = [];

    /** @var (Closure(Menu, object): void)|null the app's own menu (`menu`); null: made from the resources and pages */
    private ?Closure $menu = null;

    /** @var array<string, array{?string, int}> the icon and sort of menu groups, by label (`group`) */
    private array $groups = [];

    /** @var list<Closure(Menu, object): void> what modules add to the menu (`extendMenu`) */
    private array $menuExtensions = [];

    /** @var list<Closure(object, Page): bool> checks every page must pass besides its own (`guardPages`) */
    private array $pageGuards = [];

    /** @var array<class-string<\Kabinet\Resource>, Extension> what modules add to resources (`extend`), by resource class */
    private array $extensions = [];

    /** @var (Closure(object): bool)|null who may sign in to the panel (`allow`) */
    private ?Closure $allowed = null;

    /**
     * Who may sign in to the panel at all, such as `fn (User $user) => $user->is_staff`: the app's users
     * table may hold customers too. Checked at sign-in and on every request after it.
     *
     * @param  Closure(object): bool  $rule
     */
    public function allow(Closure $rule): self
    {
        $this->allowed = $rule;

        return $this;
    }

    /** Whether `user` may use the panel. Without `allow` nobody may: a forgotten rule must not open it to every user. */
    public function allows(object $user): bool
    {
        $rule = $this->allowed ?? throw new LogicException('The panel has no access rule: call `allow(fn ($user) => …)` on it.');

        return $rule($user) === true;
    }

    /**
     * Calls `listener` for every record the panel changes (`RecordChanged`), inside the change's
     * transaction. Plugins (a change log, webhooks, a search index) hang off this.
     *
     * @param  Closure(RecordChanged): void  $listener
     */
    public function listen(Closure $listener): self
    {
        Backend::events()->listen($listener);

        return $this;
    }

    /**
     * `GET …/resources/{resource}/records/{id}/{name}`, served as the panel's own (signed in,
     * JSON out) by whichever adapter runs it: `handler` gets the request and the route's resource
     * name and record key, unchecked, and answers 404 / 403 the way the record's own routes do.
     *
     * @param  Closure(Request, string, string): Response  $handler
     */
    public function recordRoute(string $name, Closure $handler): self
    {
        $this->recordRoutes[$name] = $handler;

        return $this;
    }

    /**
     * A plugin's own API under a resource: `GET` or `POST /kabinet/resources/{resource}/{name}`, with the panel's
     * middleware, such as a filter component's search or its saved queries. The handler gets the core's request
     * and the resource's name; it checks access itself, as `recordRoute`'s does. The panel's own routes win.
     *
     * @param  Closure(Request, string): Response  $handler
     */
    public function resourceRoute(string $name, Closure $handler, string $method = 'GET'): self
    {
        in_array($method, ['GET', 'POST'], true) || throw new \InvalidArgumentException("Resource route `{$name}`: GET or POST, not {$method}.");
        $this->resourceRoutes["{$method} {$name}"] = $handler;

        return $this;
    }

    /** What a plugin serves under a resource as `name` for `method` (`resourceRoute`); none is 404. */
    public function serveResourceRoute(string $method, string $name, Request $request, string $resource): Response
    {
        $handler = $this->resourceRoutes["{$method} {$name}"] ?? throw new HttpError(404);

        return $handler($request, $resource);
    }

    /** What a plugin serves under a record as `name` (`recordRoute`); none is 404. */
    public function serveRecordRoute(string $name, Request $request, string $resource, string $id): Response
    {
        $handler = $this->recordRoutes[$name] ?? throw new HttpError(404);

        return $handler($request, $resource, $id);
    }

    /**
     * Keys a plugin adds to every resource schema, under `extensions`, such as `fn ($resource) => ['history' => true]`
     * for the resources it serves. Two plugins giving one key is an error.
     *
     * @param  Closure(\Kabinet\Resource, object): array  $extra
     */
    public function extendSchema(Closure $extra): self
    {
        $this->schemaExtras[] = $extra;

        return $this;
    }

    /** What plugins add to `resource`'s schema for `user` (`extendSchema`), its `extensions`. */
    public function schemaExtras(Resource $resource, object $user): array
    {
        $all = [];
        foreach ($this->schemaExtras as $extra) {
            foreach ($extra($resource, $user) as $key => $value) {
                array_key_exists($key, $all) && throw new LogicException("Resource `".$resource::NAME."` schema: two plugins add `{$key}`.");
                $all[$key] = $value;
            }
        }

        return $all;
    }

    /**
     * ponytail: no startup check that every NOT NULL column comes from a form field or preset
     * (Rust panics on registration); a create without one fails with a 500. Add it when resources multiply.
     *
     * @param  class-string<\Kabinet\Resource>  $resource
     */
    public function resource(string $resource): self
    {
        self::checkName('Resource', $resource, $resource::NAME, $this->resources);
        if (! in_array($resource::FORM_MODE, ['page', 'modal', 'drawer'], true)) {
            throw new LogicException("Resource `{$resource}`: FORM_MODE `".$resource::FORM_MODE.'` is not `page`, `modal` or `drawer`.');
        }
        if (! in_array($resource::VIEW_MODE, [null, 'page', 'modal', 'drawer'], true)) {
            throw new LogicException("Resource `{$resource}`: VIEW_MODE `".$resource::VIEW_MODE.'` is not `page`, `modal` or `drawer`.');
        }
        $this->resources[$resource::NAME] = $registered = new $resource;
        $this->validated = false;
        $resource::MODEL === '' || Scope::show($resource::MODEL);
        Scope::register($registered);
        $registered->extendWith($this->extensionOf($resource));
        $registered->deletesFiles();
        foreach ($registered->metrics() as $metric) {
            if (isset($this->metrics[$metric->name])) {
                throw new LogicException('Resource `'.$resource::NAME."`: metric `{$metric->name}` is already registered.");
            }
            $this->metrics[$metric->name] = [$registered, $metric];
        }

        return $this;
    }

    /**
     * Adds fields, columns, filters or actions to a resource another module owns, whether it is registered
     * yet or not (or ever): `$kabinet->extend(ManagerResource::class, fn (Extension $e) => $e->fields(…)->columns(…))`.
     * The resource places them (`extensionFields` and its siblings), or they go last. They pass the same
     * access checks as the resource's own.
     *
     * @param  class-string<\Kabinet\Resource>  $resource
     * @param  Closure(Extension): mixed  $add
     */
    public function extend(string $resource, Closure $add): self
    {
        $this->extensionOf($resource)->addBy($add);
        $this->validated = false;

        return $this;
    }

    private function extensionOf(string $resource): Extension
    {
        return $this->extensions[$resource] ??= new Extension;
    }

    /** @param  class-string<Page>  $page */
    public function page(string $page): self
    {
        self::checkName('Page', $page, $page::NAME, $this->pages);
        $this->pages[$page::NAME] = new $page;
        $this->validated = false;

        return $this;
    }

    /**
     * Registers every resource and page class under `directory`, whose classes live in `namespace` by PSR-4
     * (`discover(app_path('Kabinet'), 'App\\Kabinet')`), in class-name order: `SORT` orders the menu.
     * Abstract classes and anything else are skipped.
     */
    public function discover(string $directory, string $namespace): self
    {
        if (! is_dir($directory)) {
            return $this;
        }
        $classes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                $relative = substr($file->getPathname(), strlen(rtrim($directory, '/\\')) + 1, -4);
                $classes[] = rtrim($namespace, '\\').'\\'.str_replace(['/', '\\'], '\\', $relative);
            }
        }
        sort($classes);
        foreach ($classes as $class) {
            if (! class_exists($class) || (new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            match (true) {
                is_subclass_of($class, Resource::class) => $this->resource($class),
                is_subclass_of($class, Page::class) => $this->page($class),
                default => null,
            };
        }

        return $this;
    }

    /** A name is the resource's or page's address in URLs: one missing or taken is the developer's bug. */
    private static function checkName(string $kind, string $class, string $name, array $taken): void
    {
        if ($name === '') {
            throw new LogicException("{$kind} `{$class}` has no NAME.");
        }
        if (isset($taken[$name])) {
            throw new LogicException("{$kind} `{$class}`: NAME `{$name}` is already registered.");
        }
    }

    /**
     * Builds the whole menu instead of the one made from the resources and pages: `build` adds entries to the
     * menu's root, per request, for the signed-in user. A resource or page left out stays reachable by its URL.
     *
     *     $kabinet->menu(fn (Menu $menu, User $user) => $menu->add(
     *         Menu::page(DashboardPage::class),
     *         Menu::group('Catalog', [Menu::resource(ProductResource::class)])->icon('package'),
     *     ));
     *
     * @param  Closure(Menu, object): mixed  $build
     */
    public function menu(Closure $build): self
    {
        $this->menu = $build;

        return $this;
    }

    /**
     * The markup a `RichEditor` without its own `allow`, `disallow` or `raw` keeps: `['allow' => ['elements' => [...],
     * 'attributes' => [...]]]`, `['disallow' => [...]]` (the same shape), `['raw' => true]`, or `[]` for BASIC.
     * `component`: the editor of one without its own, as `component` takes it, such as
     * `'component' => ['kabinet/TinyMce', ['license_key' => 'gpl']]`.
     */
    public function richText(array $markup): self
    {
        RichEditor::byDefault($markup);

        return $this;
    }

    /**
     * The icon and sort of the menu group `label`, the one resources' and pages' `GROUP` names: `group('Comments',
     * icon: 'message-square', sort: 10)`, once for every resource in it. A group no menu has is left alone,
     * as menus are built per user; a group given its own icon or sort (`Menu::group(...)->icon()`) keeps it.
     */
    public function group(string $label, ?string $icon = null, int $sort = 0): self
    {
        $this->groups[$label] = [$icon, $sort];

        return $this;
    }

    /**
     * Adds to the menu, whichever way it is built: for modules that bring their own links. Called in the
     * order registered, after the menu itself; `$menu->in('Sales')` finds a group or makes it.
     *
     * @param  Closure(Menu, object): mixed  $extend
     */
    public function extendMenu(Closure $extend): self
    {
        $this->menuExtensions[] = $extend;

        return $this;
    }

    /**
     * The menu `user` sees. Without `menu`: the pages, then the resources (but those with `MENU = false`), in
     * registration order, each in its `GROUP` path; `SORT` reorders them.
     *
     * @return list<array>
     */
    public function menuFor(object $user): array
    {
        $root = Menu::group('');
        if ($this->menu !== null) {
            ($this->menu)($root, $user);
        } else {
            foreach ($this->pages as $page) {
                $root->in(...$page::group())->add(Menu::page($page::class));
            }
            foreach (array_filter($this->resources, fn (Resource $resource) => $resource::MENU) as $resource) {
                $root->in(...$resource::group())->add(Menu::resource($resource::class));
            }
        }
        foreach ($this->menuExtensions as $extend) {
            $extend($root, $user);
        }
        $root->style($this->groups);

        return $root->entries($this, $user);
    }

    /** @return array<string, \Kabinet\Resource> every registered resource by name, whoever asks, in registration order */
    public function registeredResources(): array
    {
        return $this->resources;
    }

    /** @return array<string, Page> every registered page by name, whoever asks, in registration order */
    public function registeredPages(): array
    {
        return $this->pages;
    }

    /**
     * A check every page must pass besides its own `allows`, such as a permissions plugin's: a page
     * opens only when each returns true.
     *
     * @param  Closure(object, Page): bool  $guard
     */
    public function guardPages(Closure $guard): self
    {
        $this->pageGuards[] = $guard;

        return $this;
    }

    /** Whether `user` may open `page`: every guard and the page itself allow it. */
    public function opens(Page $page, object $user): bool
    {
        foreach ($this->pageGuards as $guard) {
            if ($guard($user, $page) !== true) {
                return false;
            }
        }

        return $page->allows($user);
    }

    /** The registered resource called `name`, whoever asks; null when there is none. */
    public function registeredResource(string $name): ?Resource
    {
        return $this->resources[$name] ?? null;
    }

    /** The registered page called `name`, whoever asks; null when there is none. */
    public function registeredPage(string $name): ?Page
    {
        return $this->pages[$name] ?? null;
    }

    /** The resource called `name`, if `user` may open it: unknown is 404, off limits is 403. */
    public function get(string $name, object $user): Resource
    {
        $resource = $this->resources[$name] ?? throw new HttpError(404);

        return $resource->viewableBy($user) ? $resource : throw new HttpError(403);
    }

    /** @return list<array{name: string, label: string, icon?: string}> the menu: only resources `user` may open */
    public function links(object $user): array
    {
        return array_map(fn (Resource $resource) => self::menuItem($resource::NAME, $resource::label(), $resource::ICON), $this->viewable($user));
    }

    /** @return list<\Kabinet\Resource> the resources `user` may open, in menu order */
    public function viewable(object $user): array
    {
        return array_values(array_filter($this->resources, fn (Resource $resource) => $resource->viewableBy($user)));
    }

    /**
     * Global search: up to 5 records of each resource in `user`'s menu, found by its own list search,
     * in menu order; resources with none are left out.
     *
     * @return list<array{resource: string, label: string, records: list<array>}>
     */
    public function search(object $user, string $term): array
    {
        $groups = [];
        foreach ($this->viewable($user) as $resource) {
            $records = $resource->search($user, $term);
            if ($records !== []) {
                $groups[] = ['resource' => $resource::NAME, 'label' => $resource::label(), 'records' => $records];
            }
        }

        return $groups;
    }

    /** The page called `name`, if `user` may open it: unknown is 404, off limits is 403. */
    public function getPage(string $name, object $user): Page
    {
        $page = $this->pages[$name] ?? throw new HttpError(404);

        return $this->opens($page, $user) ? $page : throw new HttpError(403);
    }

    /**
     * The metric called `name` with its resource, if `user` may see it: they may view the resource and
     * the metric allows them. Unknown is 404, off limits is 403.
     *
     * @return array{\Kabinet\Resource, Metric}
     */
    public function metric(string $name, object $user): array
    {
        $metric = $this->metrics[$name] ?? throw new HttpError(404);

        return $this->showsMetric($name, $user) ? $metric : throw new HttpError(403);
    }

    private function showsMetric(string $name, object $user): bool
    {
        [$resource, $metric] = $this->metrics[$name];

        return $resource->viewableBy($user) && $metric->allows($user);
    }

    /** @return list<array{name: string, label: string, icon?: string}> the pages `user` may open */
    public function pageLinks(object $user): array
    {
        $allowed = array_filter($this->pages, fn (Page $page) => $this->opens($page, $user));

        return array_values(array_map(fn (Page $page) => self::menuItem($page::NAME, $page::label(), $page::ICON), $allowed));
    }

    /** What the user may open: `icon` only when it has one. The menu's groups are in `menu`. */
    private static function menuItem(string $name, string $label, ?string $icon): array
    {
        return ['name' => $name, 'label' => $label, ...($icon === null ? [] : ['icon' => $icon])];
    }

    /**
     * Checks every tree, of custom pages and of resources' `pages`, against the registered resources,
     * every resource's field and filter dependencies (`depends_on`, `visible_when`, a column's
     * `filter` and `edit`) and its infolist's keys: a mistake in one is the developer's bug, so it fails the boot,
     * not a request. Call it after the app's registrations; the API calls it again only if something was
     * registered since (a plugin's resource), so a page may name a resource registered after it.
     */
    public function validate(): self
    {
        if ($this->validated) {
            return $this;
        }
        // Built anew: a second run must not list a relation's pages twice.
        $this->relations = [];
        foreach ($this->pages as $name => $page) {
            $this->validateTree($page->layout(), "Page `{$name}`", []);
            foreach ($page->actions() as $action) {
                $action->isOnPage() || throw new LogicException("Page `{$name}` action `{$action->name}`: a page's actions are `Action::page`.");
                $action->validate("Page `{$name}`");
            }
        }
        foreach ($this->resources as $name => $resource) {
            $resource->extendedForm()->validateDependencies("Resource `{$name}` form");
            self::validateMultiples($name, $resource);
            $resource->hasModel() && $resource->extendedForm()->validateRelated("Resource `{$name}` form", $resource::MODEL);
            self::validateRelatedSorts($name, $resource);
            $resource->extendedTable()->validate("Resource `{$name}` table", $resource->extendedForm(), $resource->hasModel());
            $resource->checkOpens("Resource `{$name}` table", $resource->extendedTable()->getOpens());
            $resource->hasModel() || self::validateCustom("Resource `{$name}`", $resource);
            $source = $resource->source();
            if (($source instanceof Source\Writes || $source instanceof Source\Deletes) && ! $source instanceof Source\Finds) {
                throw new LogicException("Resource `{$name}`: its source writes or deletes records it can't find; implement `Finds` too.");
            }
            foreach (array_filter([$resource::SEARCH_TITLE, $resource::SEARCH_SUBTITLE]) as $key) {
                $resource->extendedTable()->column($key) ?? throw new LogicException("Resource `{$name}`: no column `{$key}` for its search hits.");
            }
            $resource->checkExtensions("Resource `{$name}`");
            foreach ($resource->allActions() as $action) {
                $action->isOnPage() && throw new LogicException("Resource `{$name}` action `{$action->name}`: `Action::page` belongs on a page.");
                $action->validate("Resource `{$name}`");
            }
            $resource->infolist()?->validate("Resource `{$name}` infolist", $resource->extendedForm(), $resource->extendedTable());
            foreach ($resource->metrics() as $metric) {
                $metric->validate("Resource `{$name}` metric `{$metric->name}`");
            }
            foreach ($resource->extendedPages() as $screen => $blocks) {
                $allowed = match ($screen) {
                    'create' => ['form'],
                    'view' => ['infolist', 'actions', 'record_filter', 'relation'],
                    'edit' => ['form', 'actions', 'record_filter', 'relation'],
                    default => isset($resource->recordPagesByName()[$screen]) ? ['infolist', 'actions', 'record_filter', 'relation'] : [],
                };
                $this->validateTree($blocks, "Resource `{$name}` page `{$screen}`", $allowed, $resource, $resource->recordPagesByName()[$screen] ?? null);
            }
        }
        $this->validated = true;

        return $this;
    }

    /** A many-to-many field (`RelationshipSelect::multiple`) names its model's many-to-many relationship. */
    private static function validateMultiples(string $name, Resource $resource): void
    {
        foreach ($resource->extendedForm()->fields() as $field) {
            if ($field instanceof Form\RelationshipSelect && $field->isMultiple()
                && ! ($resource->hasModel() && (Backend::relations()->many($resource::MODEL, $field->getRelationship()->name)['links'] ?? false))) {
                throw new LogicException("Resource `{$name}` form field `{$field->key}`: `multiple` needs a many-to-many relationship `{$field->getRelationship()->name}` on the resource's model.");
            }
        }
    }

    /** A relation column (`topic.title`) sorts by its related record's value: a to-one relation has one per row, a to-many many. */
    private static function validateRelatedSorts(string $name, Resource $resource): void
    {
        $table = $resource->extendedTable();
        foreach ($table->columnKeys() as $key) {
            $column = $table->column($key);
            $relationship = $column->relationship();
            if ($resource->hasModel() && $column->isSortable() && ! $column->sortsByQuery() && $relationship !== null && ! $relationship->isReference()
                && Backend::relations()->many($resource::MODEL, $relationship->name) !== null) {
                throw new LogicException("Resource `{$name}` column `{$key}`: `{$relationship->name}` is a to-many relation, so there is no one value to sort by.");
            }
        }
    }

    /**
     * A resource with a custom source has no model's query or records: only standalone actions, which get the
     * checked list query instead (an export), metrics answer by `using`, and a form keeps to fields that need no model.
     */
    private static function validateCustom(string $where, Resource $resource): void
    {
        foreach ($resource->allActions() as $action) {
            $action->target === Action::STANDALONE || throw new LogicException("{$where} action `{$action->name}`: record and bulk actions run on a model's records; a custom source has standalone ones only.");
        }
        foreach ($resource->metrics() as $metric) {
            $metric->hasUsing() || throw new LogicException("{$where} metric `{$metric->name}`: a custom source's metric answers by `using`.");
        }
        foreach ($resource->extendedForm()->fields() as $field) {
            $needsModel = $field instanceof Form\FileUpload || ($field instanceof Form\RelationshipSelect && ! $field->getRelationship()->isReference());
            $needsModel && throw new LogicException("{$where} field `{$field->key}`: files and model relationships need a model; pick another resource's records with `to()`.");
        }
    }

    /**
     * @param  list<string>  $allowed  what only some trees may hold: `form`, `infolist`, `actions`, `record_filter`, `relation`
     * @param  Resource|null  $owner  the resource whose page it is
     * @param  RecordPage|null  $page  that page, when it is one of the resource's own record pages
     */
    private function validateTree(array $blocks, string $where, array $allowed, ?Resource $owner = null, ?RecordPage $page = null): void
    {
        $this->validateGrids($blocks, $where);
        $leaves = Block::leaves($blocks);
        $tables = array_filter($leaves, fn (array $block) => $block['type'] === 'table');
        $this->validateMasters($tables, $where);
        $byId = array_column(array_filter($tables, fn (array $table) => isset($table['id'])), null, 'id');
        foreach ($leaves as $block) {
            $this->validateLeaf($block, $where, $allowed, $byId);
            if (isset($block['relation'])) {
                $this->validateRelation($block, $where, $allowed, $owner, $page);
            }
        }
    }

    /**
     * A relation manager lists a to-many relation of the page's record, of the model the table's resource
     * lists. What it is (has-many, many-to-many) and its foreign key come from the model; one relation
     * is listed by one resource, which is what `via` names.
     */
    private function validateRelation(array $block, string $where, array $allowed, ?Resource $owner, ?RecordPage $page): void
    {
        $fail = fn (string $why) => self::fail($where, $why, $block);
        in_array('relation', $allowed, true) && $owner !== null || $fail('`relation` belongs only on a resource\'s view and edit pages');
        (isset($block['master']) || isset($block['record_filter'])) && $fail('a table takes its parent from one of `master`, `record_filter` and `relation`');
        $name = $block['relation']['name'];
        $many = $owner->hasModel() ? Backend::relations()->many($owner::MODEL, $name) : null;
        $many ?? $fail('no to-many relation `'.$name.'` on '.($owner->hasModel() ? $owner::MODEL : 'a resource without a model'));
        $child = $this->resources[$block['resource']];
        $child::MODEL === $many['model'] || $fail("relation `{$name}` holds {$many['model']}, not resource `{$block['resource']}`'s ".($child::MODEL ?: 'records'));
        $known = $this->relations[$owner::NAME][$name]['resource'] ?? $block['resource'];
        $known === $block['resource'] || $fail("relation `{$name}` is already listed by resource `{$known}`");
        $this->relations[$owner::NAME][$name] = [
            'resource' => $block['resource'], 'links' => $many['links'], 'foreign_key' => $many['foreign_key'],
            'keys' => $many['keys'] ?? array_filter([$many['foreign_key']]),
            'pivot' => $this->pivotForm($block, $many, $fail),
            // The pages listing it; null for the view or edit page, which the resource's policy alone guards.
            'pages' => [...$this->relations[$owner::NAME][$name]['pages'] ?? [], $page],
        ];
    }

    /**
     * A many-to-many relation manager's link fields (`Block::relation(pivot: …)`), as a form, or null without any.
     * They write the link's own columns, so they pick no other records and take no files: those are a record's.
     */
    private function pivotForm(array $block, array $many, Closure $fail): ?Form\Form
    {
        $fields = $block['relation']['pivot'] ?? [];
        if ($fields === []) {
            return null;
        }
        $name = $block['relation']['name'];
        $many['links'] || $fail("`pivot` belongs to a many-to-many relation, and `{$name}` owns its records");
        ($many['pivot'] ?? false) || $fail("relation `{$name}`'s links keep no values of their own (pivot columns) in this backend");
        foreach ($fields as $field) {
            $field instanceof Form\Field || $fail('`pivot` lists form fields');
            $picks = $field instanceof Form\RelationshipSelect || $field instanceof Form\MorphToSelect || $field instanceof Form\FileUpload || $field instanceof Form\FileInput;
            $picks && $fail("pivot field `{$field->key}` picks records or files, which a link doesn't hold; use a `Select` with options");
        }
        $form = Form\Form::make($fields);
        $form->validateDependencies("Relation `{$name}` pivot");

        return $form;
    }

    /**
     * `list` narrowed to the record its `via` names, for `child`'s list (and what runs on it): the record of
     * a resource `user` may view (404, 403), found in their scope (404), whose page lists that relation
     * with `child` (404). Without `via`, `list` as it is.
     */
    public function within(Resource $child, ListQuery $list, object $user): ListQuery
    {
        if ($list->via === []) {
            return $list;
        }
        ['resource' => $name, 'record' => $id, 'relation' => $relation] = $list->via;
        $parent = $this->relationOf($name, $relation, $user);
        $parent[1]['resource'] === $child::NAME || throw new HttpError(404);

        $record = $parent[0]->find($user, $id) ?? throw new HttpError(404);
        self::expectListed($parent[1], $user, $record);

        return $list->within($record, $relation);
    }

    /**
     * A relation that only record pages with their own `authorize` list is theirs: `user` reaches it on
     * `record` only through a page that lets them in (403 otherwise, as the page itself answers).
     *
     * @param  array{pages: list<?RecordPage>}  $relation
     */
    public static function expectListed(array $relation, object $user, object $record): void
    {
        foreach ($relation['pages'] as $page) {
            if ($page === null || $page->allows($user, $record)) {
                return;
            }
        }
        throw new HttpError(403);
    }

    /**
     * Resource `name` (if `user` may view it) and how its pages list `relation`; 404 when they don't.
     *
     * @return array{Resource, array{resource: string, links: bool, foreign_key: ?string, pivot: ?Form\Form}}
     */
    public function relationOf(string $name, string $relation, object $user): array
    {
        $resource = $this->get($name, $user);

        return [$resource, $this->relations[$name][$relation] ?? throw new HttpError(404)];
    }

    /** `columns` is 1..12, or weights 1..12, one per child. */
    private function validateGrids(array $blocks, string $where): void
    {
        foreach ($blocks as $block) {
            $columns = $block['type'] === 'grid' ? ($block['columns'] ?? null) : null;
            $inRange = fn ($n) => is_int($n) && $n >= 1 && $n <= 12;
            if (is_array($columns)) {
                count($columns) === count($block['children']) || self::fail($where, 'a grid needs one weight per child', $block);
                array_filter($columns, $inRange) === $columns || self::fail($where, 'grid weights are 1..12', $block);
            } elseif ($columns !== null && ! $inRange($columns)) {
                self::fail($where, 'grid `columns` is 1..12', $block);
            }
            $this->validateGrids($block['type'] === 'tabs' ? array_merge(...array_column($block['tabs'], 'children')) : ($block['children'] ?? []), $where);
        }
    }

    /** Links between the tables of one tree: ids are unique, a `master` is another table of the tree, no cycles. */
    private function validateMasters(array $tables, string $where): void
    {
        $byId = [];
        foreach ($tables as $table) {
            if (isset($table['id'])) {
                isset($byId[$table['id']]) && self::fail($where, "block id `{$table['id']}` is used twice", $table);
                $byId[$table['id']] = $table;
            }
        }

        foreach ($tables as $table) {
            if (! isset($table['master'])) {
                continue;
            }
            $master = $table['master']['block'];
            isset($table['record_filter']) && self::fail($where, 'a table takes its parent from `master` or `record_filter`, not both', $table);
            $master === ($table['id'] ?? null) && self::fail($where, 'a table cannot be its own `master`', $table);
            isset($byId[$master]) || self::fail($where, "no table `{$master}` on this page for `master`", $table);

            for ($seen = [$table['id'] ?? null]; $master !== null; $master = $byId[$master]['master']['block'] ?? null) {
                in_array($master, $seen, true) && self::fail($where, "the `master` chain through `{$master}` is a cycle", $table);
                $seen[] = $master;
            }
        }
    }

    /**
     * Against the resource's full definition: who may see an action or a filter is the request's business.
     *
     * @param  array<string, array>  $tables  the tree's tables by `id`
     */
    private function validateLeaf(array $block, string $where, array $allowed, array $tables): void
    {
        $fail = fn (string $why) => self::fail($where, $why, $block);
        if ($block['type'] === 'component') {
            return;
        }
        if ($block['type'] === 'metric') {
            [$resource] = $this->metrics[$block['name']] ?? $fail("no metric `{$block['name']}` in the panel");
            // The card sends the table's filters to the metric's endpoint: they must be its resource's.
            if (isset($block['table'])) {
                $table = $tables[$block['table']] ?? $fail("no table `{$block['table']}` on this page for the metric's `table`");
                $table['resource'] === $resource::NAME || $fail("table `{$block['table']}` lists `{$table['resource']}`, not the metric's resource `".$resource::NAME.'`');
            }

            return;
        }

        $resource = $this->resources[$block['resource']] ?? $fail("no resource `{$block['resource']}` in the panel");
        $belongs = [
            'form' => 'a `form` block belongs only on a resource\'s create and edit pages',
            'infolist' => 'an `infolist` block belongs only on a resource\'s view page',
            'actions' => 'an `actions` block belongs only on a resource\'s view and edit pages',
        ];
        if (isset($belongs[$block['type']]) && ! in_array($block['type'], $allowed, true)) {
            $fail($belongs[$block['type']]);
        }
        if (isset($block['record_filter']) && ! in_array('record_filter', $allowed, true)) {
            $fail('`record_filter` belongs only on a resource\'s view and edit pages');
        }
        if (isset($block['open']['form']) && ! in_array($block['open']['form'], ['page', 'modal', 'drawer'], true)) {
            $fail("form mode `{$block['open']['form']}` is not `page`, `modal` or `drawer`");
        }
        if (isset($block['open']['view']) && ! in_array($block['open']['view'], ['page', 'modal', 'drawer'], true)) {
            $fail("view mode `{$block['open']['view']}` is not `page`, `modal` or `drawer`");
        }
        if ($block['type'] === 'infolist' && $resource->infolist() === null) {
            $fail("resource `{$block['resource']}` has no infolist");
        }

        if (isset($block['per_page']) && ($block['per_page'] < 1 || $block['per_page'] > 100)) {
            $fail("`per_page` {$block['per_page']} is not 1 to 100");
        }
        if ($block['type'] === 'table' && isset($block['columns'])) {
            $block['columns'] === [] && $fail('`columns` names at least one column');
            foreach (array_diff($block['columns'], $resource->extendedTable()->columnKeys()) as $key) {
                $fail("no column `{$key}` in resource `{$block['resource']}`'s table");
            }
        }

        $actions = array_map(fn (Action $action) => $action->name, $resource->allActions());
        foreach (array_diff($block['actions'] ?? $block['names'] ?? [], $actions) as $name) {
            $fail("no action `{$name}` in resource `{$block['resource']}`");
        }

        $table = $resource->extendedTable();
        $filters = [...array_keys($block['filters'] ?? []), ...array_filter([$block['record_filter'] ?? null, $block['master']['filter'] ?? null])];
        foreach ($filters as $key) {
            $table->filter((string) $key) ?? $fail("no filter `{$key}` in resource `{$block['resource']}`");
        }
    }

    private static function fail(string $where, string $why, array $block): never
    {
        throw new LogicException("{$where}: {$why}, in block ".json_encode($block, JSON_UNESCAPED_SLASHES).'.');
    }

    /**
     * `blocks` as `user` gets them, for custom pages and resource pages alike: no block of a resource
     * they may not view (nor a detail of such a table), no metric they may not see, only actions their
     * resource schema has, and no container left empty by that. A metric block gets what it shows.
     */
    public function layout(array $blocks, object $user, ?Resource $owner = null): array
    {
        $tables = array_column(array_filter(Block::leaves($blocks), fn (array $block) => isset($block['id'])), null, 'id');

        return $this->prune($blocks, $user, $tables, $owner);
    }

    /** @param  array<string, array>  $tables  the tree's tables by `id` */
    private function prune(array $blocks, object $user, array $tables, ?Resource $owner): array
    {
        return array_values(array_filter(array_map(fn (array $block) => $this->block($block, $user, $tables, $owner), $blocks)));
    }

    private function block(array $block, object $user, array $tables, ?Resource $owner): ?array
    {
        if ($block['type'] === 'tabs') {
            $block['tabs'] = array_values(array_filter(array_map(
                fn (array $tab) => [...$tab, 'children' => $this->prune($tab['children'], $user, $tables, $owner)],
                $block['tabs'],
            ), fn (array $tab) => $tab['children'] !== []));

            return $block['tabs'] === [] ? null : $block;
        }
        if (isset($block['children'])) {
            // Keys kept: a grid's weights go with the children that stay.
            $children = array_filter(array_map(fn (array $child) => $this->block($child, $user, $tables, $owner), $block['children']));
            if (is_array($block['columns'] ?? null)) {
                $block['columns'] = array_values(array_intersect_key($block['columns'], $children));
            }
            $block['children'] = array_values($children);

            return $block['children'] === [] ? null : $block;
        }

        if ($block['type'] === 'component') {
            return $block;
        }
        if ($block['type'] === 'metric') {
            return $this->showsMetric($block['name'], $user)
                ? [...$this->metrics[$block['name']][1]->schema(), ...array_intersect_key($block, ['table' => true])]
                : null;
        }
        if (! $this->shows($block, $user, $tables)) {
            return null;
        }
        $resource = $this->resources[$block['resource']];
        $allowed = fn (array $names) => array_values(array_intersect($names, array_map(fn (Action $action) => $action->name, $resource->actionsFor($user))));
        if (isset($block['actions'])) {
            $block['actions'] = $allowed($block['actions']);
        }
        if ($block['type'] === 'actions') {
            $block['names'] = $allowed($block['names']);

            return $block['names'] === [] ? null : $block;
        }
        if (isset($block['relation'])) {
            $link = $this->relations[$owner::NAME][$block['relation']['name']];
            $block['relation'] += array_filter(['kind' => $link['links'] ? 'many_to_many' : 'has_many', 'foreign_key' => $link['foreign_key']]);
            $pivot = $link['pivot']?->for($user)->schema($block['resource']) ?? [];
            if ($pivot === []) {
                unset($block['relation']['pivot']);
            } else {
                $block['relation']['pivot'] = $pivot;
            }
            // Every row is the page record's: the columns that only say so are noise.
            $columns = $resource->extendedTable()->columnKeys();
            if (! isset($block['columns']) && array_intersect($columns, $link['keys']) !== []) {
                $block['columns'] = array_values(array_diff($columns, $link['keys']));
            }
        }

        return $block;
    }

    /** `user` may view the block's resource, and its master's up the chain: a detail means nothing without its master. */
    private function shows(array $block, object $user, array $tables): bool
    {
        $master = $block['master']['block'] ?? null; // `validate` saw the resource registered and the chain end

        return $this->resources[$block['resource']]->viewableBy($user)
            && ($master === null || $this->shows($tables[$master], $user, $tables));
    }
}
