<?php

namespace Kabinet\Http;

use Closure;
use JsonException;
use Kabinet\Action;
use Kabinet\Backend;
use Kabinet\BulkResult;
use Kabinet\Dependencies;
use Kabinet\Effect;
use Kabinet\Form\Field;
use Kabinet\Form\FileUpload;
use Kabinet\Form\Form;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\RichEditor;
use Kabinet\Form\Select;
use Kabinet\Key;
use Kabinet\Kabinet;
use Kabinet\Protocol;
use Kabinet\Relationship;
use Kabinet\Resource;
use Kabinet\Source\Deletes;
use Kabinet\Source\Finds;
use Kabinet\Source\Page;
use Kabinet\Source\Writes;
use Kabinet\Table\Filter;
use Kabinet\Table\ImageColumn;
use Kabinet\Table\ListQuery;
use Kabinet\Table\SelectFilter;
use Kabinet\Table\Table;
use Kabinet\Trash;
use Kabinet\Version;
use Kabinet\Validation\ValidationError;
use stdClass;
use Throwable;

/**
 * The panel's API without HTTP: one handler per route, a `Request` and the route's parameters in,
 * a `Response` out. The adapter routes to them, signed in, and writes the response.
 *
 * Every endpoint of a resource first checks that the user may open it at all (`viewAny`), every
 * read goes through its policy scope and the fields the user may see, and every write through a
 * per-record ability check.
 *
 * What a resource's source can't do has no route (`Resource::source`): without `Finds` its records
 * have no URLs (404); without `Writes` or `Deletes` the methods that would change them are not
 * allowed (405) where reading still is.
 */
final class Api
{
    /**
     * The most records one bulk command takes: by `ids`, or by `all` when the action runs in the request.
     * Each is a query and a transaction of its own; a queued action over `all` is the worker's and has no cap.
     */
    public const BULK_LIMIT = 1000;


    public function __construct(private readonly Kabinet $kabinet)
    {
        // Again only after a later registration, such as a plugin's resource added once the app had validated.
        $kabinet->validate();
    }

    public function bootstrap(Request $request): Response
    {
        $user = $request->user;

        return Response::json([
            'protocol' => Protocol::VERSION,
            'resources' => $this->kabinet->links($user),
            'pages' => $this->kabinet->pageLinks($user),
            'menu' => $this->kabinet->menuFor($user),
            'theme' => Backend::themeSettings(),
            ...(Backend::buttonsSetting() !== null ? ['buttons' => Backend::buttonsSetting()] : []),
            ...(Backend::headingsSetting() !== null ? ['headings' => Backend::headingsSetting()] : []),
            ...(Backend::timezoneSetting() !== null ? ['timezone' => Backend::timezoneSetting()] : []),
            ...(Backend::brandSetting() !== [] ? ['brand' => Backend::brandSetting()] : []),
            ...(Backend::pluginOptionsSetting() !== [] ? ['plugins' => Backend::pluginOptionsSetting()] : []),
            'locale' => Backend::translator()->locale(),
            // Polling stays on even with a push: a dropped socket misses what was sent meanwhile.
            'notifications' => ['poll' => 30, 'realtime' => Backend::notifications()->realtime($user)],
        ]);
    }

    /** `?q=…`: every resource's own search at once (`Kabinet::search`). A blank `q` finds nothing. */
    public function search(Request $request): Response
    {
        $term = $request->query['q'] ?? null;

        return Response::json(['data' => is_string($term) && trim($term) !== '' ? $this->kabinet->search($request->user, $term) : []]);
    }

    /** A schema depends on the client's protocol (`Protocol::component`): a cache keeps one per version. */
    public function schema(Request $request, string $resource): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $infolist = $resource->infolistFor($user);

        return self::perProtocol([
            'version' => 1,
            'resource' => $resource::NAME,
            'label' => $resource::label(),
            ...($resource::heading() === null ? [] : ['title' => $resource::heading()]),
            // What the user may do to the resource as a whole; `_can` on each record says the rest.
            'can' => ['create' => $resource->creatable($user)],
            'form' => $resource->extendedForm()->for($user)->schema($resource::NAME),
            'table' => [
                ...$resource->extendedTable()->for($user)->schema($resource::NAME),
                // Rows without keys: nothing to select or open, and no actions on them.
                ...($resource->source() instanceof Finds ? [] : ['keyed' => false]),
                ...self::keyColumn($resource, $user),
            ],
            ...($infolist === null ? [] : ['infolist' => $infolist->schema()]),
            'actions' => array_map(fn (Action $action) => $action->schema($resource::NAME, $user), $resource->actionsFor($user)),
            'open' => ['form' => $resource::FORM_MODE, ...($resource::VIEW_MODE === null ? [] : ['view' => $resource::VIEW_MODE])],
            'pages' => $this->resourcePages($resource, $user),
            ...self::extensions($this->kabinet->schemaExtras($resource, $user)),
        ]);
    }

    /** Plugins' keys apart from the panel's own: written only when there is any. */
    private static function extensions(array $extras): array
    {
        return $extras === [] ? [] : ['extensions' => $extras];
    }

    /** The column that shows a model's key (`key_column`): the client then shows no key column of its own. */
    private static function keyColumn(Resource $resource, object $user): array
    {
        if (! $resource->hasModel()) {
            return [];
        }
        $key = Backend::records()->keyName($resource::MODEL);

        return $resource->extendedTable()->for($user)->column($key) === null ? [] : ['key_column' => $key];
    }

    public function page(Request $request, string $page): Response
    {
        $user = $request->user;
        $page = $this->kabinet->getPage($page, $user);

        return self::perProtocol([
            'version' => 1,
            'page' => $page::NAME,
            'label' => $page::label(),
            ...($page::heading() === null ? [] : ['title' => $page::heading()]),
            'layout' => $this->kabinet->layout($page->layout(), $user),
            ...self::pageActions($page, $user),
        ]);
    }

    /** @return array{actions?: list<array>} */
    private static function pageActions(\Kabinet\Page $page, object $user): array
    {
        $actions = array_map(fn (Action $action) => $action->schema($page::NAME, $user), $page->actionsFor($user));

        return $actions === [] ? [] : ['actions' => $actions];
    }

    /**
     * A page's action (`Action::page`): `{ values? }`, validated, then run once in a transaction. The answer is
     * `{ effect? }`, as a standalone action's. Only a user who may open the page runs it.
     */
    public function pageAction(Request $request, string $page, string $action): Response
    {
        $user = $request->user;
        [$action, $scope] = $this->pageActionFor($page, $action, $user);
        $values = $action->received(self::values(self::input($request)), $user, $scope);
        try {
            $effect = $action->runOnPage($user, $values);
        } catch (Throwable $failure) {
            throw Action::refusal($failure) ?? $failure;
        }

        return Response::json($effect === null ? new stdClass : ['effect' => $effect]);
    }

    /** A page's own `GET` endpoint (`Page::endpoints`), for a user who may open the page. */
    public function pageGet(Request $request, string $page, string $endpoint): Response
    {
        return $this->endpoint($request, $page, "GET {$endpoint}");
    }

    /** A page's own `POST` endpoint, as `pageGet`. */
    public function pagePost(Request $request, string $page, string $endpoint): Response
    {
        return $this->endpoint($request, $page, "POST {$endpoint}");
    }

    private function endpoint(Request $request, string $page, string $endpoint): Response
    {
        $handler = $this->kabinet->getPage($page, $request->user)->endpoints()[$endpoint] ?? throw new HttpError(404);

        return $handler($request);
    }

    private static function perProtocol(array $schema): Response
    {
        return Response::json($schema, headers: ['Vary' => Protocol::HEADER]);
    }

    /**
     * The metric's numbers over the records the user may see: the handler gets the scope, it can't pick
     * one. The resource list's `filter[…]` and `search` narrow it as they narrow the list (a bad one is a
     * 422); `sort` and `page` mean nothing to a number.
     */
    public function metric(Request $request, string $metric): Response
    {
        $user = $request->user;
        [$resource, $metric] = $this->kabinet->metric($metric, $user);
        $list = $this->kabinet->within($resource, ListQuery::of($request->query), $user);
        $list = new ListQuery(search: $list->search, filter: $list->filter, via: $list->via, parent: $list->parent, relation: $list->relation);
        $range = $request->query['range'] ?? null;
        if (! $resource->hasModel()) {
            return Response::json($metric->dataFor($resource->extendedTable()->for($user)->resolve($list, $user), $user, $range));
        }
        $records = Backend::queries()->unordered($resource->listed($user, $list));

        return Response::json($metric->data($records, $range));
    }

    public function index(Request $request, string $resource): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $table = $resource->extendedTable()->for($user);
        $list = $this->kabinet->within($resource, ListQuery::of($request->query), $user);
        // Every record while filters or a search narrow the list; asked first, so the list's own query is the last.
        $all = $table->countsTotal() && (($list->search ?? '') !== '' || $list->filter !== [])
            ? $resource->list($user, new ListQuery(1, 1, via: $list->via, parent: $list->parent, relation: $list->relation))->total
            : null;
        $page = $resource->list($user, $list);
        $rows = $resource->rows($table, $page->records, $user);
        $keyed = $resource->source() instanceof Finds;
        $total = $page->total;
        // Without pages, the one page holds every row.
        $perPage = $table->pageSize($list) ?? max($total, 1);

        $pivots = $this->pivotsOf($list, $page->records, $user);

        return Response::json([
            'data' => array_map(
                fn (object $record, array $row, ?array $pivot) => $keyed
                    ? [...self::listed($resource, $user, $record, $row, $table), ...($pivot === null ? [] : ['pivot' => (object) $pivot])]
                    : [...$row, 'values' => (object) $row['values']],
                $page->records,
                $rows,
                $pivots,
            ),
            'meta' => [
                'page' => $table->isPaginated() ? $list->page : 1,
                'per_page' => $perPage,
                'filtered' => $total,
                'last_page' => max((int) ceil($total / $perPage), 1),
                ...($all === null ? [] : ['total' => $all]),
            ],
            // An object even when empty: the protocol's `summaries` is a map.
            'summaries' => (object) $page->summaries,
            ...(($chips = $table->chips($list->filter)) === [] ? [] : ['chips' => $chips]),
        ]);
    }

    /**
     * A many-to-many relation manager's rows' link values (`Block::relation(pivot: …)`), as its pivot fields show them
     * to `user`, one per record; nulls for any other list.
     *
     * @param  list<object>  $records
     * @return list<?array<string, mixed>>
     */
    private function pivotsOf(ListQuery $list, array $records, object $user): array
    {
        $pivot = $list->parent === null ? null : $this->kabinet->relationOf($list->via['resource'], $list->relation, $user)[1]['pivot'];
        if ($pivot === null || $records === []) {
            return array_fill(0, count($records), null);
        }
        $shown = $pivot->for($user);
        $keys = array_map(fn (Field $field) => $field->key, $pivot->fields());

        return array_map(
            fn (?array $values) => $shown->valuesOf($values ?? []),
            Backend::relations()->pivots($list->parent, $list->relation, $records, $keys),
        );
    }

    public function show(Request $request, string $resource, string $id): Response
    {
        $resource = $this->kabinet->get($resource, $request->user);
        $record = self::findViewable($resource, $request->user, $id);

        return Response::json(self::read($resource, $request->user, $record));
    }

    /** `GET …/resources/{resource}/{route}`: what a plugin serves under a resource (`Kabinet::resourceRoute`). */
    public function resourceRoute(Request $request, string $resource, string $route): Response
    {
        return $this->kabinet->serveResourceRoute('GET', $route, $request, $resource);
    }

    /** `POST …/resources/{resource}/{route}`, as `resourceRoute`. */
    public function postResourceRoute(Request $request, string $resource, string $route): Response
    {
        return $this->kabinet->serveResourceRoute('POST', $route, $request, $resource);
    }

    /** `GET …/records/{id}/{route}`: what a plugin serves under a record (`Kabinet::recordRoute`). */
    public function recordRoute(Request $request, string $resource, string $id, string $route): Response
    {
        return $this->kabinet->serveRecordRoute($route, $request, $resource, $id);
    }

    /**
     * The record as its view page shows it: the infolist's entries. A resource without one has no view page.
     * `?page=`: as its record page shows it (`Resource::recordPages`), which may have no infolist.
     */
    public function view(Request $request, string $resource, string $id): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $page = isset($request->query['page']) ? $resource->recordPagesByName()[(string) $request->query['page']] ?? throw new HttpError(404) : null;
        $infolist = $resource->infolistFor($user);
        $page === null && $infolist === null && throw new HttpError(404);
        $record = self::findViewable($resource, $user, $id);
        $page === null || $page->allows($user, $record) || throw new HttpError(403);
        $read = $infolist === null ? ['values' => []] : $infolist->read($record, $resource->values($record), $user);
        $data = ['id' => $resource->key($record), ...$read];

        return Response::json(self::withAbilities($resource, $user, $record, $data));
    }

    public function store(Request $request, string $resource): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $values = self::values(self::input($request));

        self::expectSource($resource, Writes::class);
        $resource->allows($user, 'create') || throw new HttpError(403);
        // `via`: made in a relation manager, it is the page record's (the record is read, not changed).
        $via = $this->kabinet->within($resource, ListQuery::of($request->query), $user);
        if ($via->parent !== null && $this->kabinet->relationOf($via->via['resource'], $via->relation, $user)[1]['links']) {
            // Linking the new record changes the page record too.
            self::authorize($this->kabinet->get($via->via['resource'], $user), $user, 'update', $via->parent);
        }
        // One transaction: the uploads a create takes are given back if it fails.
        $record = Backend::records()->transaction(fn () => $resource->create($user, $values, $via->parent, $via->relation));

        return Response::json(self::read($resource, $user, $record), 201);
    }

    public function update(Request $request, string $resource, string $id): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $input = self::input($request);
        self::expectSource($resource, Finds::class);
        self::expectSource($resource, Writes::class);

        $record = Backend::records()->transaction(function () use ($resource, $user, $id, $input) {
            $record = self::findScoped($resource, $user, $id, lock: true);
            self::expect($resource, $record, trashed: false);
            self::authorize($resource, $user, 'update', $record);
            self::expectVersion($resource, $record, $input);

            // Read back as stored there: the new version is the stored row's, not the values the save was given.
            return $resource->update($user, $record, self::values($input));
        });

        return Response::json(self::read($resource, $user, $record));
    }

    /**
     * Lifecycle (concept §10.1): resolve → find in scope and lock → authorize → check the version →
     * validate → run, all in one transaction. A handler's 4xx (`abort(403, 'Only drafts…')`) is the
     * user's answer, with its text. A record the action deleted (or put in the trash) answers
     * `{ effect: deleted }`, not the record.
     */
    public function recordAction(Request $request, string $resource, string $id, string $action): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $action = $resource->action($action, [Action::RECORD], $user);
        $input = self::input($request);
        $effect = Backend::records()->transaction(function () use ($resource, $user, $id, $action, $input) {
            $record = self::findScoped($resource, $user, $id, lock: true);
            self::expect($resource, $record, trashed: false);
            self::expectRunnable($action, $user, $record);
            self::expectVersion($resource, $record, $input);
            $values = $action->received(self::values($input), $user, 'resources/'.$resource::NAME.'/actions/'.$action->name, $record);
            try {
                return $action->runOn($resource, $user, $record, $values);
            } catch (Throwable $failure) {
                throw Action::refusal($failure) ?? $failure;
            }
        });

        // Read again: the handler may have changed anything, in SQL or in another table.
        $record = $resource->find($user, $id);
        if ($record === null || $resource->trashed($record)) {
            return Response::json(['effect' => Effect::deleted()]);
        }
        $data = self::read($resource, $user, $record);
        if ($effect !== null) {
            $data['effect'] = $effect;
        }

        return Response::json($data);
    }

    /** `GET …/records/{id}/actions/{action}`: a `for_record` action's form for the record, checked as a run is. */
    public function recordActionForm(Request $request, string $resource, string $id, string $action): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $action = $resource->action($action, [Action::RECORD], $user);
        $record = self::findScoped($resource, $user, $id);
        self::expect($resource, $record, trashed: false);
        self::expectRunnable($action, $user, $record);
        $form = $action->formSchema($resource::NAME, $user, $record);

        return Response::json($form === [] ? new \stdClass : ['form' => $form]);
    }

    /** The policy's ability, as on a selection (`Action::apply`): a read-only resource's actions still run. */
    private static function expectRunnable(Action $action, object $user, object $record): void
    {
        $denial = Backend::access()->denial($user, $action->getAbility(), $record);
        $denial === null || throw new HttpError(403, $denial);
        $action->isVisibleFor($record) || throw new HttpError(403, Action::UNAVAILABLE);
    }

    /**
     * Into the trash for a soft-deleting resource, for good otherwise; `?force=true` deletes for good
     * a soft-deleting resource's record, in the trash or not.
     */
    public function destroy(Request $request, string $resource, string $id): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        self::expectSource($resource, Finds::class);
        self::expectSource($resource, Deletes::class);
        $force = $resource->softDeletes() && filter_var($request->query['force'] ?? false, FILTER_VALIDATE_BOOLEAN);

        try {
            // A transaction, a savepoint inside another: Postgres aborts the whole transaction on a failed statement.
            // The record is checked locked, in it: as it is when deleted.
            Backend::records()->transaction(function () use ($resource, $user, $id, $force) {
                $record = self::findScoped($resource, $user, $id, lock: true);
                self::expect($resource, $record, trashed: $force ? null : false);
                self::authorize($resource, $user, $force ? 'forceDelete' : 'delete', $record);
                $resource->delete($user, $record, $force);
            });
        } catch (Throwable $failure) {
            Trash::inUse($failure) || throw $failure;
            throw new HttpError(409, Trash::MESSAGES['in_use']);
        }

        return Response::empty();
    }

    /** Takes a record out of the trash; a resource that deletes for good has no trash. */
    public function restore(Request $request, string $resource, string $id): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $resource->softDeletes() || throw new HttpError(404);
        $record = Backend::records()->transaction(function () use ($resource, $user, $id) {
            $record = self::findScoped($resource, $user, $id, lock: true);
            self::expect($resource, $record, trashed: true);
            self::authorize($resource, $user, 'restore', $record);
            $resource->restore($user, $record);

            return $record;
        });

        return Response::json(self::read($resource, $user, $record));
    }

    /**
     * A bulk action: `{ ids, values? }`, or `{ all: true, query?, values? }` for every record the list
     * query `query` matches, all pages, in the list's order (`ids` aren't read). Validates before
     * anything runs, so a bad form or filter is a 422 even for a queued action. Then each record is
     * found, authorized and run on its own, in its own transaction. `ids` is a wish list: each record
     * still goes through the scope and the policy. A queued action over all matching resolves the
     * query in the worker, when it runs.
     *
     * A standalone action: `{ values?, query? }`, validated, then run once on the user's records,
     * which `query` narrows and orders as the list's query string does; `ids` aren't read. A queued
     * one answers 202 with a run, as a queued bulk action does.
     */
    public function resourceAction(Request $request, string $resource, string $action): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $action = $resource->action($action, [Action::BULK, Action::STANDALONE], $user);
        $input = self::input($request);
        if ($action->target === Action::STANDALONE) {
            return $this->standalone($resource, $action, $user, $input);
        }
        $all = ($input['all'] ?? null) === true;
        if ($all) {
            $query = self::query($input);
            // Built, not run: a bad filter or sort is a 422 here.
            $matching = $resource->listed($user, $this->kabinet->within($resource, ListQuery::parse($query), $user));
        } else {
            self::expectIds($input);
        }
        $values = $action->received(self::values($input), $user, 'resources/'.$resource::NAME.'/actions/'.$action->name);

        if ($action->isQueued()) {
            $run = $all
                ? Backend::queue()->matching($resource, $action, $user, $query, $values)
                : Backend::queue()->bulk($resource, $action, $user, $input['ids'], $values);

            return self::queued($run);
        }

        if ($all && Backend::queries()->count(Backend::queries()->unordered($matching)) > self::BULK_LIMIT) {
            throw new ValidationError(['all' => ['Too many records for one request: at most '.self::BULK_LIMIT.'. Narrow the list, or make the action queued.']]);
        }
        $ids = $all ? Key::all($matching) : $input['ids'];
        if ($action->isTogether()) {
            return Response::json($action->runTogether($resource, $user, $ids, $values));
        }
        $result = new BulkResult(count($ids));
        // ponytail: one query and transaction per record, so all matching is O(rows) round trips;
        // batch the reads when lists outgrow a request's time limit (or queue the action).
        foreach ($ids as $id) {
            $result->add($id, $action->apply($resource, $user, $id, $values));
        }

        return Response::json($result);
    }

    private function standalone(Resource $resource, Action $action, object $user, array $input): Response
    {
        // A form action has no fields of its own: it takes the record form's values as they are.
        $values = $action->fillsForm() ? self::values($input) : $action->received(self::values($input), $user, 'resources/'.$resource::NAME.'/actions/'.$action->name);
        $query = self::query($input);
        // A bad filter or sort is a 422 here, before anything runs.
        $records = $resource->listed($user, $this->kabinet->within($resource, ListQuery::parse($query), $user));
        // A form action's edit form names its record; checked here too, so a refusal isn't a failed run.
        $id = $action->fillsForm() && is_scalar($input['record'] ?? null) && $input['record'] !== '' ? (string) $input['record'] : null;
        $record = Action::formRecord($resource, $user, $id);

        if ($action->isQueued()) {
            return self::queued(Backend::queue()->standalone($resource, $action, $user, $query, $values, $id));
        }
        $effect = $action->run($user, $records, $values, $record);

        // An object even without an effect: the protocol's answer is `{ effect? }`.
        return Response::json($effect === null ? new stdClass : ['effect' => $effect]);
    }

    /**
     * `GET …/records/{id}/relations/{relation}/options`: the records `user` may link to the record in a
     * many-to-many `relation` — the related resource's list search a page at a time, or one `value`'s label.
     */
    public function relationOptions(Request $request, string $resource, string $id, string $relation): Response
    {
        $user = $request->user;
        [, $related] = $this->linking($user, $resource, $id, $relation);
        $text = fn (string $key) => is_string($value = $request->query[$key] ?? null) ? $value : null;
        $page = self::optionsPage($request);
        $per = Relationship::OPTIONS_PER_PAGE;
        $listed = $text('value') !== null
            ? new Page(array_filter([$related->find($user, $text('value'))]))
            : $related->list($user, new ListQuery(page: $page, perPage: $per, search: $related->extendedTable()->for($user)->isSearchable() ? $text('search') : null));
        $data = array_values(array_map(
            fn (object $record) => ['value' => $related->key($record), 'label' => $related->title($user, $record) ?? $related->key($record)],
            [...$listed->records],
        ));

        return self::optionsList($data, $listed->total !== null && $page * $per < $listed->total);
    }

    /**
     * `POST …/relations/{relation}/attach`: links `ids` to the record; one already linked stays so. With pivot fields
     * (`Block::relation(pivot: …)`), every new link gets `values`, checked as an action's form checks its values.
     */
    public function attach(Request $request, string $resource, string $id, string $relation): Response
    {
        return $this->link($request, $resource, $id, $relation, attach: true);
    }

    /** `POST …/relations/{relation}/detach`: unlinks `ids` from the record; the records themselves stay. */
    public function detach(Request $request, string $resource, string $id, string $relation): Response
    {
        return $this->link($request, $resource, $id, $relation, attach: false);
    }

    private function link(Request $request, string $resource, string $id, string $relation, bool $attach): Response
    {
        $user = $request->user;
        $input = self::input($request);
        self::expectIds($input);
        Backend::records()->transaction(function () use ($user, $resource, $id, $relation, $attach, $input) {
            [$record, $related, $pivot] = $this->linking($user, $resource, $id, $relation, lock: true);
            $records = [];
            $errors = [];
            foreach ($input['ids'] as $index => $key) {
                // A record the user may not see is one they can't name.
                $found = $related->find($user, $key);
                $found === null ? $errors["ids.{$index}"] = ['The selected record is invalid.'] : $records[] = $found;
            }
            $errors === [] || throw new ValidationError($errors);
            $attach
                ? Backend::relations()->attach($record, $relation, $records, $pivot?->for($user)->accept(self::values($input), $user) ?? [])
                : Backend::relations()->detach($record, $relation, $records);
        });

        return Response::empty();
    }

    /**
     * `PATCH …/relations/{relation}/links/{related}`: the `values` of the record's link to `related`, as its pivot
     * fields check them; 404 when the relation's links have none or `related` isn't linked.
     */
    public function updateLink(Request $request, string $resource, string $id, string $relation, string $related): Response
    {
        $user = $request->user;
        $values = self::values(self::input($request));
        Backend::records()->transaction(function () use ($user, $resource, $id, $relation, $related, $values) {
            [$record, $listing, $pivot] = $this->linking($user, $resource, $id, $relation, lock: true);
            $pivot === null && throw new HttpError(404);
            $linked = $listing->find($user, $related) ?? throw new HttpError(404);
            $keys = array_map(fn (Field $field) => $field->key, $pivot->fields());
            Backend::relations()->pivots($record, $relation, [$linked], $keys)[0] ?? throw new HttpError(404);
            Backend::relations()->updatePivot($record, $relation, $linked, $pivot->for($user)->accept($values, $user));
        });

        return Response::empty();
    }

    /**
     * The record `id` of `resource`, whose pages list its many-to-many `relation`, and the resource listing
     * that relation: linking changes the record, so `user` must be allowed to update it.
     *
     * @return array{object, Resource, ?Form}
     */
    private function linking(object $user, string $resource, string $id, string $relation, bool $lock = false): array
    {
        [$parent, $link] = $this->kabinet->relationOf($resource, $relation, $user);
        $link['links'] || throw new HttpError(404);
        $related = $this->kabinet->get($link['resource'], $user);
        $record = self::findScoped($parent, $user, $id, $lock);
        self::expect($parent, $record, trashed: false);
        Kabinet::expectListed($link, $user, $record);
        self::authorize($parent, $user, 'update', $record);

        return [$record, $related, $link['pivot']];
    }

    /** The 202 of a queued action: the run the client polls (the adapter serves `…/runs/{run}`). */
    private static function queued(string $run): Response
    {
        return Response::json(['run' => $run, 'status' => 'queued'], 202);
    }

    /**
     * The options of a relationship field or filter: `?search=hard` for a select's search box,
     * `?value=2` for one option's label; `depends[category_id]=1` narrows them by the parents' values,
     * read only for the declared `depends_on`. Only fields that pick from the server have options.
     */
    public function options(Request $request, string $resource, string $field): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $form = $resource->extendedForm()->for($user);
        $table = $resource->extendedTable()->for($user);
        $text = fn (string $key) => is_string($value = $request->query[$key] ?? null) ? $value : null;
        // A form field picks first; a filter of the same key, such as a select's, may pick when the field doesn't.
        $picker = $form->field($field);
        $relationship = $picker?->picker($text('type'));
        if ($relationship === null) {
            $picker = $table->relationship($field) ?? throw new HttpError(404);
            $relationship = $picker->getRelationship();
        }
        $sent = $request->query['depends'] ?? null;
        $depends = Dependencies::of($sent, $picker->dependencies());
        // A parent's value from the query string is unchecked: one the parent doesn't offer names no options.
        foreach ($depends as $key => $value) {
            if (! self::offers($form->field($key) ?? $table->filter($key), $value, $sent, $resource, $user)) {
                return Response::json(['data' => []]);
            }
        }

        [$data, $more] = $relationship->options($resource::MODEL, $user, $text('search'), $text('value'), $picker->byColumn($depends), self::optionsPage($request));

        return self::optionsList($data, $more);
    }

    /** `?page=`, 1 when absent or not a page number: a page past the last just has no options. */
    private static function optionsPage(Request $request): int
    {
        $page = $request->query['page'] ?? null;

        return is_string($page) ? filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100_000]]) ?: 1 : 1;
    }

    /** An option list: `more` only when a next page has some. */
    private static function optionsList(array $data, bool $more): Response
    {
        return Response::json($more ? ['data' => $data, 'more' => true] : ['data' => $data]);
    }

    /**
     * Whether the parent field or filter `parent` offers `value`: a related record the user may pick, or
     * one of a select's options for its own parents' values among `sent`. Any other parent isn't a choice.
     */
    private static function offers(Field|Filter|null $parent, string $value, mixed $sent, Resource $resource, object $user): bool
    {
        $relationship = $parent instanceof RelationshipSelect || $parent instanceof SelectFilter ? $parent->getRelationship() : null;
        $depends = $parent === null ? [] : Dependencies::of($sent, $parent->dependencies());

        return match (true) {
            $relationship !== null => $relationship->find($resource::MODEL, $user, $value) !== null,
            $parent instanceof Select => $parent->isOptionFor($value, $depends, null, $user),
            $parent instanceof SelectFilter => $parent->isOptionFor($value, $depends),
            default => true,
        };
    }

    /**
     * `POST …/uploads`: one file (multipart part `file`) and its intent, the other parts: what it is for, which the
     * server checks as the save or run would. `resource` and `field` (and `record`, for an existing one) — a form's
     * file field, for who may create or update; `resource`, `action` and `field` — a resource action's `FileInput`,
     * for who may run it; `page`, `action` and `field` — a page action's. A file field and a `FileInput` answer
     * `{ upload, name }`: the upload, bound to this user and intent, for the save or run to name. A rich editor
     * with `attachments` keeps the picture at once and answers `{ url }` for its text.
     */
    public function upload(Request $request): Response
    {
        $user = $request->user;
        $intent = array_map(fn (mixed $part) => is_scalar($part) && $part !== '' ? (string) $part : null,
            array_intersect_key($request->input, ['resource' => 1, 'record' => 1, 'action' => 1, 'page' => 1, 'field' => 1]));
        $key = $intent['field'] ?? throw new HttpError(404);
        if (isset($intent['action'])) {
            [$action, $scope] = isset($intent['page'])
                ? $this->pageActionFor($intent['page'], $intent['action'], $user)
                : [$this->kabinet->get($intent['resource'] ?? throw new HttpError(404), $user)->action($intent['action'], [Action::RECORD, Action::BULK, Action::STANDALONE], $user),
                    'resources/'.$intent['resource'].'/actions/'.$intent['action']];
            $field = $action->fileInput($key) ?? throw new HttpError(404);
            $file = self::file($request, $field->refusal(...));

            return self::uploaded($user, $file, $field->intentFor($scope), self::fileName($file->name));
        }
        $resource = $this->kabinet->get($intent['resource'] ?? throw new HttpError(404), $user);
        if (isset($intent['record'])) {
            $record = self::findScoped($resource, $user, $intent['record']);
            $form = $resource->formOf($record)->for($user);
            self::expect($resource, $record, trashed: false);
            self::authorize($resource, $user, 'update', $record);
        } else {
            $resource->creatable($user) || throw new HttpError(403);
            $record = $resource->newRecord($user);
            $form = $resource->extendedForm()->for($user);
        }
        $field = $form->field($key);
        if ($field instanceof RichEditor) {
            return self::attached($request, $field, $record);
        }
        $field instanceof FileUpload || throw new HttpError(404);
        $field->isReadonlyFor($user) && throw new HttpError(403);
        $file = self::file($request, $field->refusal(...));

        return self::uploaded($user, $file, $field->intentFor($record), $field->storedName(self::fileName($file->name)));
    }

    /** Page `page`'s action `action`, which `user` may run, and its scope for uploads. */
    private function pageActionFor(string $page, string $action, object $user): array
    {
        $page = $this->kabinet->getPage($page, $user);
        $matching = array_filter($page->actions(), fn (Action $candidate) => $candidate->name === $action);
        $action = reset($matching) ?: throw new HttpError(404);
        $action->allows($user) || throw new HttpError(403);

        return [$action, 'pages/'.$page::NAME.'/actions/'.$action->name];
    }

    /** The request's file, which `refusal` takes (a 422 on `file` with its reason otherwise). */
    private static function file(Request $request, Closure $refusal): UploadedFile
    {
        $file = $request->files['file'] ?? null;
        $file = $file instanceof UploadedFile ? $file : null;
        $reason = $refusal($file);
        $reason === null || throw ValidationError::withMessages(['file' => $reason]);

        return $file;
    }

    /** The new record form's field states (`Form::states`), for whoever may create. Writes nothing. */
    public function syncNew(Request $request, string $resource): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        self::expectSource($resource, Writes::class);
        $resource->allows($user, 'create') || throw new HttpError(403);

        return self::synced($request, $resource, $resource->extendedForm(), $resource->hasModel() ? $resource->newRecord($user) : null);
    }

    /** Record `id`'s form field states: as `syncNew`, for whoever may update it. */
    public function sync(Request $request, string $resource, string $id): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        self::expectSource($resource, Writes::class);
        $record = self::findScoped($resource, $user, $id);
        self::expect($resource, $record, trashed: false);
        self::authorize($resource, $user, 'update', $record);

        return self::synced($request, $resource, $resource->formOf($record), $record);
    }

    /** `record`: the one the form edits; null for a new one of a custom source. */
    private static function synced(Request $request, Resource $resource, Form $form, ?object $record): Response
    {
        $user = $request->user;
        $form = $form->for($user);
        $values = self::formValues($request);
        $states = $resource->hasModel() ? $form->states($values, $record, $user) : $form->statesFor($values, $record === null ? null : $resource->values($record), $user);

        // An object even when empty: an empty PHP array goes out as a JSON list.
        return Response::json(['fields' => (object) $states]);
    }

    private static function uploaded(object $user, UploadedFile $file, string $intent, string $name): Response
    {
        return Response::json(['upload' => Backend::files()->upload($file, $name, $user, $intent), 'name' => $name], 201);
    }

    private static function attached(Request $request, ?Field $editor, object $record): Response
    {
        $picture = $editor instanceof RichEditor ? $editor->attachmentField() : null;
        $picture ?? throw new HttpError(404);
        $editor->isReadonlyFor($request->user) && throw new HttpError(403);
        $file = $request->files['file'] ?? null;
        $file = $file instanceof UploadedFile ? $file : null;
        $refusal = $picture->refusal($file);
        $refusal === null || throw ValidationError::withMessages(['file' => $refusal]);

        $files = $picture->files($record);
        $path = $picture->pathFor($picture->storedName(self::fileName($file->name)));
        $stream = fopen($file->path, 'rb');
        try {
            $files->writeStream($path, $stream);
        } finally {
            fclose($stream);
        }

        return Response::json(['url' => $files->url($path)], 201);
    }

    /**
     * The name an upload is kept and served under: its last part, without quotes or control
     * characters, which would break out of the `filename="…"` it's served with. A browser sends
     * `"`, CR and LF as `%22`, `%0D` and `%0A` (HTML's multipart encoding): those are read back first.
     */
    private static function fileName(string $sent): string
    {
        $path = explode('/', str_replace('\\', '/', str_ireplace(['%22', '%0D', '%0A'], ['"', "\r", "\n"], $sent)));
        $name = preg_replace('/["\x00-\x1F\x7F]/', '', end($path));

        return $name === '' ? 'file' : $name;
    }

    /**
     * Record `id`'s file in the file field or image column `field`, for whoever may view the record and see either:
     * an image inline as its bytes' type, any other file as an attachment. Never sniffed, never shared by caches.
     */
    public function recordFile(Request $request, string $resource, string $id, string $field): Response
    {
        $user = $request->user;
        $resource = $this->kabinet->get($resource, $user);
        $record = self::findViewable($resource, $user, $id);
        $form = $resource->formOf($record);
        $own = $form->file($field);
        $column = $resource->extendedTable()->for($user)->column($field);
        $column = $column instanceof ImageColumn ? $column : null;
        $column !== null || $form->for($user)->file($field) !== null || throw new HttpError(404);
        $path = ($own ?? $column)->pathOf($record) ?? throw new HttpError(404);
        $field = $own ?? $column->file();
        $files = $field->files($record);
        $files->exists($path) || throw new HttpError(404);
        $headers = [...$field->headers($path, $files), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private'];

        return Response::file($path, $headers, $field->diskOf($record));
    }

    /** A file an action made (`Effect::download`): only for the user who ran it, anyone else's is "not found". */
    public function download(Request $request, string $id): Response
    {
        Key::isUuid($id) || throw new HttpError(404);
        $files = Backend::files()->files(Effect::DOWNLOADS.'/'.Backend::access()->id($request->user)."/{$id}");

        return Response::download($files[0] ?? throw new HttpError(404));
    }

    /**
     * A record outside the scope is "not found", not "forbidden": its existence stays hidden. A resource
     * whose source has no keys has no record routes at all.
     */
    private static function findScoped(Resource $resource, object $user, string $id, bool $lock = false): object
    {
        $resource->source() instanceof Finds || throw new HttpError(404);

        return $resource->find($user, $id, $lock) ?? throw new HttpError(404);
    }

    /** A record to read: in the scope and allowed by `view`. One `view` refuses is "not found" as well. */
    private static function findViewable(Resource $resource, object $user, string $id): object
    {
        $record = self::findScoped($resource, $user, $id);
        $resource->allows($user, 'view', $record) || throw new HttpError(404);

        return $record;
    }

    /**
     * A route the resource's source can't serve (`Resource::source`): records without keys have no
     * URLs (404); a write the source doesn't do isn't allowed (405), where reading still is.
     *
     * @param  class-string  $capability  `Finds`, `Writes` or `Deletes`
     */
    private static function expectSource(Resource $resource, string $capability): void
    {
        $resource->source() instanceof $capability || throw new HttpError($capability === Finds::class ? 404 : 405);
    }

    /** The record as its form shows it, with the form itself when the record has fields of its own (`Form::forRecord`). */
    private static function read(Resource $resource, object $user, object $record): array
    {
        $form = $resource->formOf($record)->for($user);
        $links = $resource->hasModel() ? $form->links($record, $user) : [];

        return self::withAbilities($resource, $user, $record, [
            'id' => $resource->key($record),
            'values' => [...$form->valuesOf($resource->attributes($record)), ...$links],
            ...($resource->extendedForm()->variesByRecord() ? ['form' => $form->schema($resource::NAME)] : []),
        ]);
    }

    /**
     * The record's envelope: `{ id, values, display? }` completed by its `title`, what this user may
     * do to it (`can`, §16.1, with the record actions they may run on it now) and its `version`. A
     * deleted record says so (`trashed`) and may only be restored or purged; a live one looks as it always has.
     */
    /** The resource's block trees: index, create, edit and view, and its record pages under `record`. */
    private function resourcePages(Resource $resource, object $user): array
    {
        $trees = array_map(fn (array $blocks) => $this->kabinet->layout($blocks, $user, $resource), $resource->extendedPages());
        $record = array_map(
            fn ($page) => ['name' => $page->name, 'label' => $page->label, 'layout' => $trees[$page->name]],
            array_values($resource->recordPagesByName()),
        );

        return [...array_diff_key($trees, $resource->recordPagesByName()), ...($record === [] ? [] : ['record' => $record])];
    }

    private static function withAbilities(Resource $resource, object $user, object $record, array $data, ?string $title = null): array
    {
        $title ??= $resource->title($user, $record);
        if ($title !== null) {
            $data = ['id' => $data['id'], 'title' => $title, ...$data];
        }
        // An object even when empty: an empty PHP array goes out as a JSON list.
        $data['values'] = (object) $data['values'];
        $data['version'] = $resource->version($record);
        $may = fn (string $ability) => $resource->allows($user, $ability, $record);
        if (! $resource->trashed($record)) {
            $source = $resource->source();
            $actions = $resource->actionsOn($user, $record);
            $labels = $actions === null ? [] : $resource->actionLabelsOn($record, $actions);
            $data['can'] = [
                'update' => $source instanceof Writes && $may('update'),
                'delete' => $source instanceof Deletes && $may('delete'),
                ...($actions === null ? [] : ['actions' => $actions]),
                ...($labels === [] ? [] : ['labels' => $labels]),
            ];

            return $data;
        }
        $data['trashed'] = true;
        $data['can'] = ['update' => false, 'delete' => false, 'restore' => $may('restore'), 'force_delete' => $may('forceDelete')];

        return $data;
    }

    /** A list row's envelope: its title is one of the row's values, not read again. */
    private static function listed(Resource $resource, object $user, object $record, array $row, Table $table): array
    {
        return self::withAbilities($resource, $user, $record, ['id' => $resource->key($record), ...$row], $resource->title($user, $record, $row['values'], $table));
    }

    /** A 403 that says the policy's reason, when it gives one. */
    private static function authorize(Resource $resource, object $user, string $ability, object $record): void
    {
        $denial = $resource->denial($user, $ability, $record);
        $denial === null || throw new HttpError(403, $denial);
    }

    /** A 409 unless `record` is in the trash (`trashed: true`), live (`false`) or either (null). Only a model's can be in the trash. */
    private static function expect(Resource $resource, object $record, ?bool $trashed): void
    {
        $reason = $resource->hasModel() ? Trash::refusal($record, $trashed) : null;
        $reason === null || throw new HttpError(409, Trash::MESSAGES[$reason]);
    }

    /**
     * A 409 when the command's `version` isn't the record's: someone changed it since the client read
     * it. Without one (or blank) there's no check. `record` is locked, so it can't change before the write.
     */
    private static function expectVersion(Resource $resource, object $record, array $input): void
    {
        $version = $input['version'] ?? null;
        $version === null || $version === $resource->version($record) || throw new HttpError(409, Version::CONFLICT, HttpError::STALE);
    }

    /** The form's values in a command body: `{ "values": { … } }`, absent meaning none. Errors stay keyed by field. */
    private static function values(array $input): array
    {
        $values = $input['values'] ?? [];
        if (! is_array($values) || ($values !== [] && array_is_list($values))) {
            throw ValidationError::withMessages(['body' => 'The values must be an object.']);
        }

        return $values;
    }

    /** A command's list query string (`query`), absent or null meaning none. */
    private static function query(array $input): string
    {
        $query = $input['query'] ?? null;
        if ($query !== null && ! is_string($query)) {
            throw ValidationError::withMessages(['query' => 'The query field must be a string.']);
        }

        return $query ?? '';
    }

    /** `ids`: a list of keys, which are strings even where the table stores integers: `3` is not a key, `"3"` is. */
    private static function expectIds(array $input): void
    {
        $ids = $input['ids'] ?? null;
        $errors = [];
        if ($ids === null || $ids === []) {
            $errors['ids'] = ['The ids field is required.'];
        } elseif (! is_array($ids) || ! array_is_list($ids)) {
            $errors['ids'] = ['The ids field must be a list.'];
        } elseif (count($ids) > self::BULK_LIMIT) {
            $errors['ids'] = ['The ids field must not have more than '.self::BULK_LIMIT.' items.'];
            $ids = [];
        }
        foreach (is_array($ids) ? $ids : [] as $index => $id) {
            if (! is_string($id)) {
                $errors["ids.{$index}"] = ["The ids.{$index} field must be a string."];
            }
        }
        $errors === [] || throw new ValidationError($errors);
    }

    /**
     * A sync body's `values`, absent meaning none. Checked in the JSON itself: PHP reads both `[]` and
     * `{}` as an empty array, and only the object is the form's values.
     */
    private static function formValues(Request $request): array
    {
        $input = self::input($request);
        $sent = json_decode($request->content)->values ?? new stdClass;
        $sent instanceof stdClass || throw ValidationError::withMessages(['values' => 'The values must be an object.']);

        return $input['values'] ?? [];
    }

    /** The body as a JSON object: bad JSON is a 400, a body that isn't an object a 422 on `input`. */
    private static function input(Request $request): array
    {
        try {
            $body = json_decode($request->content, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $invalid) {
            throw new HttpError(400, 'Invalid JSON body: '.$invalid->getMessage());
        }
        if (! $body instanceof stdClass) {
            throw ValidationError::withMessages(['input' => 'The input field must be an array.']);
        }

        // The adapter's cleaned copy: text trimmed, blank text null.
        return $request->input;
    }
}
