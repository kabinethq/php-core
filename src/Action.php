<?php

namespace Kabinet;

use Closure;
use Kabinet\Form\Field;
use Kabinet\Form\FileInput;
use Kabinet\Form\Form;
use Kabinet\Form\MorphToSelect;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Http\HttpError;
use Kabinet\Http\UploadedFile;
use LogicException;
use Throwable;

/**
 * A command on one record, on a selection of records, or on none (concept §10), with an optional form.
 *
 * An action only says what to do to one record. The panel resolves it, finds the record through
 * the policy scope, authorizes, validates the form and runs the handler in a transaction, so a
 * handler can't skip any of those steps.
 */
final class Action
{
    public const RECORD = 'record';

    public const BULK = 'bulk';

    public const STANDALONE = 'standalone';

    /** The refusal of a record action its `visible` condition leaves out for the record. */
    public const UNAVAILABLE = 'This action is not available for this record.';

    private string $label;

    private ?string $confirm = null;

    private ?string $group = null;

    private bool $inMenu = false;

    private bool $queued = false;

    private bool $together = false;

    /** A page's action (`page`): no records, the handler takes the user and the values. */
    private bool $onPage = false;

    /** A record form's action (`form`): takes the unsaved form's values, returns values for it. */
    private bool $fills = false;

    private bool $destructive = false;

    private ?string $icon = null;

    /** Where a record action's button shows (`showOn`); null: a table's rows and the view page. */
    private ?array $showOn = null;

    private ?string $button = null;

    /** The policy ability each record is checked against; a standalone action's, the model (`standalone`). Null: the default (`getAbility`). */
    private ?string $ability = null;

    /** The state a record must be in: live (`false`), in the trash (`true`), or either (null). */
    private ?bool $trashed = false;

    /** @var list<Field> */
    private array $form = [];

    /** @var (Closure(object): list<Field>)|null */
    private ?Closure $recordFields = null;

    /** @var (Closure(object): string)|null */
    private ?Closure $labelOf = null;

    /** @var list<Closure(array, ?object): array> the form's checks over several fields (`rule`) */
    private array $rules = [];

    /** @var (Closure(object): bool)|null */
    private ?Closure $authorize = null;

    /** @var (Closure(object): bool)|null */
    private ?Closure $visible = null;

    /** @param  Closure(object, object, array): ?Effect  $handler  takes the user, the record (or the records' query) and the values */
    private function __construct(public readonly string $name, public readonly string $target, private readonly Closure $handler)
    {
        $this->label = ucfirst($name);
    }

    /**
     * An action on one record, such as `Action::record('ship', fn ($user, $order, $values) => …)`.
     * `$values` are the form's validated values. It may return an `Effect` for the client.
     */
    public static function record(string $name, Closure $handler): self
    {
        return new self($name, self::RECORD, $handler);
    }

    /** An action on each selected record. A record that fails doesn't stop the others. */
    public static function bulk(string $name, Closure $handler): self
    {
        return new self($name, self::BULK, $handler);
    }

    /**
     * An action on no record, such as `Action::standalone('import', fn ($user, $records, $values) => …)`.
     * `$records` are the live records the user may see, as a query: the handler works within them.
     * It may return an `Effect` for the client.
     */
    public static function standalone(string $name, Closure $handler): self
    {
        // No record to check: whoever may list the records may run it, until `ability` asks for more.
        return (new self($name, self::STANDALONE, $handler))->ability('viewAny');
    }

    /**
     * An action of a custom page (`Page::actions`), on no records at all, such as
     * `Action::page('invite', fn ($user, $values) => Mail::to($values['email'])->send(new Invite))`.
     * It may return an `Effect`. Who may run it: whoever may open the page, until `authorize` asks for more.
     */
    public static function page(string $name, Closure $handler): self
    {
        $action = new self($name, self::STANDALONE, $handler);
        $action->onPage = true;

        return $action;
    }

    /**
     * A button in a resource's record form, new or edited, that hands the form's unsaved values to
     * `handler` and puts the values it returns back into the form, saving nothing, such as
     * `Action::form('summarize', fn ($user, array $values) => ['summary' => Llm::summary($values['body'])])`.
     * `$values` are as the form sent them, not validated: the save validates what the user keeps.
     * `$record`: the record an edit form edits (found in the user's scope, live, and allowed `update`), null in a new one's,
     * such as `fn ($user, array $values, ?Post $post) => …`; it holds what the form doesn't send (read-only fields, files).
     * Queued (`queued`), the handler runs in the worker and the form takes its values when the run is done.
     * Who may run it: whoever may list the records, until `ability` or `authorize` asks for more.
     */
    public static function form(string $name, Closure $handler): self
    {
        $action = self::standalone($name, $handler);
        $action->fills = true;

        return $action;
    }

    public function fillsForm(): bool
    {
        return $this->fills;
    }

    /**
     * The record a form action runs for (`form`): `id` found in the user's scope, live and allowed `update`,
     * as a save of the form checks it; null for a new record's form.
     */
    public static function formRecord(Resource $resource, object $user, ?string $id): ?object
    {
        if ($id === null) {
            return null;
        }
        $record = $resource->find($user, $id) ?? throw new HttpError(404);
        $resource->hasModel() && Trash::refusal($record, false) !== null && throw new HttpError(404);
        $denial = $resource->denial($user, 'update', $record);
        $denial === null || throw new HttpError(403, $denial);

        return $record;
    }

    public function isOnPage(): bool
    {
        return $this->onPage;
    }

    /**
     * The built-in bulk actions of `Resource::bulkDeletes`: `delete`, and for a soft-deleting resource
     * `restore` and `force_delete`. Each checks its own policy ability, not `update`.
     *
     * @param  string  $records  what the confirmations call the records, such as `orders`
     * @param  Closure(object): bool  $authorize
     * @return list<self>
     */
    public static function deleting(string $records, bool $soft, Closure $authorize): array
    {
        $delete = self::bulk('delete', fn ($user, object $record) => Backend::records()->delete($record, force: false))
            ->checks('delete', trashed: false)->destructive()->confirm("Delete the selected {$records}?");
        $actions = [$delete];
        if ($soft) {
            $actions[] = self::bulk('restore', fn ($user, object $record) => Backend::records()->restore($record))
                ->checks('restore', trashed: true)->confirm("Restore the selected {$records}?");
            $actions[] = self::bulk('force_delete', fn ($user, object $record) => Backend::records()->delete($record, force: true))
                ->checks('forceDelete', trashed: null)->label('Delete permanently')->destructive()
                ->confirm("Permanently delete the selected {$records}? This can't be undone.");
        }

        return array_map(fn (self $action) => $action->authorize($authorize), $actions);
    }

    /**
     * Who may run the action at all, such as `->authorize(fn (User $user) => $user->role === Role::Editor)`.
     * Filament's word: `visible` only shapes the UI, `authorize` is the check. Here one implies the
     * other — an action the user may not run is absent from the schema too.
     *
     * @param  Closure(object): bool  $authorize
     */
    public function authorize(Closure $authorize): self
    {
        $this->authorize = $authorize;

        return $this;
    }

    public function allows(object $user): bool
    {
        return $this->authorize === null || ($this->authorize)($user) === true;
    }

    /**
     * Which records a record action is for now, such as `->visible(fn (Order $order) => $order->status === OrderStatus::Paid)`.
     * Another record leaves it out of its `can.actions`, and running it there is refused (403) before the handler.
     *
     * @param  Closure(object): bool  $visible
     */
    public function visible(Closure $visible): self
    {
        if ($this->target !== self::RECORD) {
            throw new LogicException("Action `{$this->name}`: only record actions depend on the record.");
        }
        $this->visible = $visible;

        return $this;
    }

    public function isVisibleFor(object $record): bool
    {
        return $this->visible === null || ($this->visible)($record);
    }

    /**
     * Whether `user` may run this record action on `record` now, checked as its endpoint checks: they
     * may run it at all, the record is live, the policy grants the action's ability and `visible` holds.
     */
    public function runsOn(object $user, object $record): bool
    {
        return $this->target === self::RECORD && $this->allows($user) && ! Trash::holds($record)
            && Backend::access()->allows($user, $this->getAbility(), $record) && $this->isVisibleFor($record);
    }

    /**
     * Its label, or for a record action a closure that words it by the record, such as
     * `fn (Letter $letter) => $letter->paused ? 'Resume' : 'Send'`: rows and the view page carry it (`can.labels`).
     * The schema's label is then the action's own, from its name, for where no record is at hand.
     *
     * @param  string|Closure(object): string  $label
     */
    public function label(string|Closure $label): self
    {
        if (is_string($label)) {
            $this->label = $label;
        } else {
            $this->target === self::RECORD || throw new LogicException("Action `{$this->name}`: only a record action has a record to word its label by.");
            $this->labelOf = $label;
        }

        return $this;
    }

    /** Its label for `record`, if it words it by the record (`label`). */
    public function labelFor(object $record): ?string
    {
        return $this->labelOf === null ? null : ($this->labelOf)($record);
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * The policy ability each record is checked against: `update` by default, `delete` for a `destructive()` one,
     * `view` for an action that only reads the record, such as one that downloads it. A standalone action checks it
     * on the model, `viewAny` by default.
     */
    public function ability(string $ability): self
    {
        $this->ability = $ability;

        return $this;
    }

    public function getAbility(): string
    {
        // As Nova: an action that destroys checks what deleting does, unless it names its own ability.
        return $this->ability ?? ($this->destructive ? 'delete' : 'update');
    }

    /** Asks the user this question before running. */
    public function confirm(string $question): self
    {
        $this->confirm = $question;

        return $this;
    }

    /** The UI shows the actions of one group together, in a dropdown labeled `group`. */
    public function group(string $group): self
    {
        $this->group = $group;

        return $this;
    }

    /** Its button goes in the `⋯` menu where it shows (a card's header, a bulk bar), not out on its own. */
    public function inMenu(): self
    {
        $this->inMenu = true;

        return $this;
    }

    /** An icon on its button: a name in the frontend's registry (Lucide's, such as `send`). */
    public function icon(string $name): self
    {
        $this->icon = $name;

        return $this;
    }

    /** How its button shows, `icon`, `label` or `both`, whatever the panel's `buttons` says. */
    public function button(string $show): self
    {
        $this->button = Backend::buttonShow($show, "Action `{$this->name}` button");

        return $this;
    }

    /** It destroys data: the UI shows it red. */
    /**
     * Where a record action's button shows: `table` (its rows), `view` (the view page), `edit` (the form of an
     * existing record), any of them. Without it: `table` and `view`. An `actions` block shows it wherever it is.
     */
    public function showOn(string ...$places): self
    {
        $unknown = array_diff($places, ['table', 'view', 'edit']);
        if (! $places || $unknown) {
            throw new \InvalidArgumentException("Action {$this->name} shows on table, view or edit, not \"".implode('", "', $unknown).'".');
        }
        $this->showOn = array_values(array_unique($places));

        return $this;
    }

    public function destructive(): self
    {
        $this->destructive = true;

        return $this;
    }

    /**
     * Runs in the background: the request only validates and answers 202 with a run to poll. A
     * queued standalone action's handler runs in the worker as `fn ($user, $records, $values, Run $run)`
     * and returns the `BulkResult` the run reports; it may leave a file on the run (`Run::keepFile`).
     */
    public function queued(): self
    {
        if ($this->target === self::RECORD) {
            throw new LogicException("Action `{$this->name}`: only bulk and standalone actions can be queued.");
        }
        // ponytail: a queued page action would need its own job; a page action that takes long dispatches one itself.
        $this->onPage && throw new LogicException("Action `{$this->name}`: a page action can't be queued.");
        // ponytail: a queued `together` would need its own job; a standalone action covers a list too long for a request.
        $this->together && throw new LogicException("Action `{$this->name}`: a together action can't be queued.");
        $this->queued = true;

        return $this;
    }

    public function isQueued(): bool
    {
        return $this->queued;
    }

    /**
     * Runs once on all the selected records, not on each: the handler gets
     * `fn ($user, list<object> $records, array $values)`, such as one export of the selection. Each
     * record is still found, in its state and authorized as for a bulk action; one that isn't is left
     * out and counted as failed. One transaction: if the handler fails, every record fails. What it
     * changes is the handler's own business, as for a standalone action: no `RecordChanged`.
     */
    public function together(): self
    {
        $this->target === self::BULK || throw new LogicException("Action `{$this->name}`: only a bulk action runs together.");
        $this->queued && throw new LogicException("Action `{$this->name}`: a together action can't be queued.");
        $this->together = true;

        return $this;
    }

    public function isTogether(): bool
    {
        return $this->together;
    }

    /**
     * Runs a `together` action on the records `ids` name, as `together` says.
     *
     * @param  list<string>  $ids
     */
    public function runTogether(Resource $resource, object $user, array $ids, array $values): BulkResult
    {
        $result = new BulkResult(count($ids));
        $found = [];
        try {
            // The records are checked locked, in the handler's transaction: as they are when it runs.
            Backend::records()->transaction(function () use ($resource, $user, $ids, $values, $result, &$found) {
                foreach ($ids as $id) {
                    $record = $resource->find($user, $id, lock: true);
                    $reason = $record === null ? 'not_found' : Trash::refusal($record, $this->trashed)
                        ?? (Backend::access()->allows($user, $this->getAbility(), $record) ? null : 'forbidden');
                    $reason === null ? $found[] = [$id, $record] : $result->add($id, $reason);
                }
                $found === [] || ($this->handler)($user, array_column($found, 1), $values);
            });
            $reason = null;
        } catch (Throwable $failure) {
            $reason = self::refusal($failure)?->getMessage();
            if ($reason === null) {
                Backend::events()->report($failure);
                $reason = 'error';
            }
        }
        foreach ($found as [$id]) {
            $result->add($id, $reason);
        }

        return $result;
    }

    /** The form's file input `key`, which takes an upload (`POST …/uploads`); null: none. */
    public function fileInput(string $key): ?FileInput
    {
        foreach ($this->form as $field) {
            if ($field instanceof FileInput && $field->key === $key) {
                return $field;
            }
        }

        return null;
    }

    /** Adds a field to the action's form. */
    public function field(Field $field): self
    {
        $this->form[] = $field;

        return $this;
    }

    /**
     * Fields that depend on the record it runs on, such as the letters of an order's own template:
     * `->forRecord(fn (Order $order) => [Select::make('letter')->options(fn () => $order->template->letters->pluck('name', 'id')->all())])`.
     * They go after the action's own, or in place of the one with the same key, as `Form::forRecord`'s do. The client
     * reads them for the record before it opens the form (`for_record`).
     *
     * @param  Closure(object): list<Field>  $fields  takes the record
     */
    public function forRecord(Closure $fields): self
    {
        $this->target === self::RECORD || throw new LogicException("Action `{$this->name}`: only a record action has a record to take fields from.");
        $this->recordFields = $fields;

        return $this;
    }

    /** The form of `record` as `user` gets it, for `for_record`. */
    public function formSchema(string $resource, object $user, object $record): array
    {
        return $this->formFor($user, $record)->schema($resource);
    }

    /** A check over several of the form's fields, as a record form's (`Form::rule`); the record is the one it runs on, or null. */
    public function rule(Closure $rule): self
    {
        $this->rules[] = $rule;

        return $this;
    }

    public function schema(string $resource, object $user): array
    {
        $schema = ['name' => $this->name, 'label' => $this->label, 'target' => $this->target];
        $display = array_filter(['show' => $this->button, 'group' => $this->group, 'menu' => $this->inMenu ?: null, 'on' => $this->showOn], fn ($value) => $value !== null);
        if ($display !== []) {
            $schema['display'] = $display;
        }
        if ($this->destructive) {
            $schema['destructive'] = true;
        }
        if ($this->icon !== null) {
            $schema['icon'] = $this->icon;
        }
        if ($this->confirm !== null) {
            $schema['confirm'] = $this->confirm;
        }
        if ($this->queued) {
            $schema['queued'] = true;
        }
        if ($this->recordFields !== null) {
            $schema['for_record'] = true;
        }
        if ($this->fills) {
            $schema['fills'] = true;
        }
        $form = $this->formFor($user)->schema($resource);
        if ($form) {
            $schema['form'] = $form;
        }

        return $schema;
    }

    /**
     * The values a client sent for the action at `scope` (`resources/products/actions/import`, `pages/tools/actions/mail`),
     * as its handler and the queue get them: a `FileInput`'s `{ upload }` taken in from this user's uploads for that
     * field, the values validated (`accept`), and each file then its path on the panel's disk.
     */
    public function received(array $values, object $user, string $scope, ?object $record = null): array
    {
        foreach ($this->form as $field) {
            $value = $values[$field->key] ?? null;
            if ($field instanceof FileInput && is_array($value) && array_keys($value) === ['upload'] && is_string($value['upload'])) {
                $path = Backend::files()->available($value['upload'], $user, $field->intentFor($scope));
                // Not this user's upload for this field: left as sent, which the field refuses as "must be a file".
                $values[$field->key] = $path === null ? $value : new UploadedFile(basename($path), $path, 0, valid: true);
            }
        }

        return array_map(fn (mixed $value) => $value instanceof UploadedFile ? $value->path : $value, $this->accept($values, $user, $record));
    }

    /** The form's values the user may write, validated: see `Form::accept`. `record`: the one a record action runs on. */
    public function accept(array $values, object $user, ?object $record = null): array
    {
        return $this->formFor($user, $record)->accept($values, $user, $record);
    }

    /**
     * Runs on one selected record: found through the scope, in the state it wants (live by default),
     * authorized (as an update by default), in its own transaction. Returns why it didn't run
     * (`not_found`, `deleted`, `not_deleted`, `forbidden`, `in_use`, a refusal's message, `error`),
     * or null when it did.
     */
    public function apply(Resource $resource, object $user, string $id, array $values): ?string
    {
        try {
            return $this->attempt($resource, $user, $id, $values);
        } catch (Throwable $failure) {
            // A failure isn't the user's business, but it mustn't stop the other records.
            Backend::events()->report($failure);

            return 'error';
        }
    }

    /**
     * As `apply`, but a failure (not a refusal) is thrown: a queued job lets the queue retry it.
     */
    public function attempt(Resource $resource, object $user, string $id, array $values): ?string
    {
        // The record is checked locked, in the transaction it is changed in: as it is when the handler runs.
        return Backend::records()->transaction(fn () => $this->attemptLocked($resource, $user, $id, $values));
    }

    private function attemptLocked(Resource $resource, object $user, string $id, array $values): ?string
    {
        $record = $resource->find($user, $id, lock: true);
        if ($record === null) {
            return 'not_found';
        }
        $state = Trash::refusal($record, $this->trashed);
        if ($state !== null) {
            return $state;
        }
        if (! Backend::access()->allows($user, $this->getAbility(), $record)) {
            return 'forbidden';
        }
        try {
            $this->runOn($resource, $user, $record, $values);

            return null;
        } catch (Throwable $failure) {
            // A refusal meant for the user, such as `abort(409, 'Out of stock')`.
            $refusal = self::refusal($failure);
            if ($refusal !== null) {
                return $refusal->getMessage();
            }
            if (Trash::inUse($failure)) {
                return 'in_use';
            }

            throw $failure;
        }
    }

    /**
     * Runs the handler on one record in its own transaction, where it then tells the listeners what
     * the handler did to the record (`Resource::acted`): an exception rolls back every write.
     * Returns the handler's effect, if any.
     */
    public function runOn(Resource $resource, object $user, object $record, array $values): ?Effect
    {
        return self::effect($user, Backend::records()->transaction(function () use ($resource, $user, $record, $values) {
            $before = $resource->snapshot($record);
            $wasTrashed = Trash::holds($record);
            $result = ($this->handler)($user, $record, $values);
            $resource->acted($user, $record, $this->name, $before, $wasTrashed);

            return $result;
        }));
    }

    /**
     * Runs a standalone action's handler on the user's records, in its own transaction. What it
     * changes is the handler's own business: no `RecordChanged`.
     */
    public function run(object $user, object $records, array $values, ?object $record = null): ?Effect
    {
        if ($this->fills) {
            return Effect::fill(($this->handler)($user, $values, $record));
        }

        return self::effect($user, Backend::records()->transaction(fn () => ($this->handler)($user, $records, $values)));
    }

    /** `failure` as a refusal meant for the user (a 4xx with its message), or null: the core's own `HttpError` or the framework's. */
    public static function refusal(Throwable $failure): ?HttpError
    {
        $error = $failure instanceof HttpError ? $failure : Backend::access()->refusal($failure);

        return $error !== null && $error->status < 500 ? $error : null;
    }

    /** A handler written as `fn (…) => $record->delete()` returns whatever that returns: only an `Effect` is one. */
    private static function effect(object $user, mixed $result): ?Effect
    {
        return $result instanceof Effect ? $result->deliverTo($user) : null;
    }

    /** Runs a page action's handler (`page`), in its own transaction. */
    public function runOnPage(object $user, array $values): ?Effect
    {
        return self::effect($user, Backend::records()->transaction(fn () => ($this->handler)($user, $values)));
    }

    /** Runs a queued standalone action's handler, in the worker's transaction (`RunStandalone`). */
    public function work(object $user, object $records, array $values, Run $run, ?object $record = null): BulkResult
    {
        if ($this->fills) {
            $result = new BulkResult(1);
            $result->succeed();
            $result->values = ($this->handler)($user, $values, $record);

            return $result;
        }

        return ($this->handler)($user, $records, $values, $run);
    }

    /** The startup check of the form's dependencies; `where` names the resource in the message. */
    public function validate(string $where): void
    {
        foreach ($this->onPage ? $this->form : [] as $field) {
            // Their options come from a resource's endpoint, and a page has none.
            if ($field instanceof RelationshipSelect || $field instanceof MorphToSelect) {
                throw new LogicException("{$where} action `{$this->name}` field `{$field->key}`: a page action's form has no related records to pick; use a `Select` with options.");
            }
        }
        foreach ($this->form as $field) {
            // Its options hang off the record's model: only a record action has one.
            $field instanceof RelationshipSelect && ! $field->getRelationship()->isReference() && $this->target !== self::RECORD
                && throw new LogicException("{$where} action `{$this->name}` field `{$field->key}`: a relationship of the model needs the record of a record action; pick from a resource with `to()`.");
        }
        Form::make($this->form)->validateDependencies("{$where} action `{$this->name}`");
    }

    private function checks(string $ability, ?bool $trashed): self
    {
        $this->ability = $ability;
        $this->trashed = $trashed;

        return $this;
    }

    /** The form as `user` gets it, with `record`'s own fields (`forRecord`): the same `visible` / `readonly` rules as a record's form. */
    private function formFor(object $user, ?object $record = null): Form
    {
        $form = Form::make($this->form);
        if ($record !== null && $this->recordFields !== null) {
            $form = $form->forRecord($this->recordFields)->of($record);
        }

        return array_reduce($this->rules, fn (Form $form, Closure $rule) => $form->rule($rule), $form)->for($user);
    }
}
