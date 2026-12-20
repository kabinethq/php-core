<?php

namespace Kabinet\Form;

use Closure;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\CustomComponent;
use Kabinet\Dependencies;
use Kabinet\Label;
use Kabinet\Relationship;
use Kabinet\Validation\Rule;
use Kabinet\Visibility;

/**
 * A form field bound to a model column. It validates its own input (`rules`, then `typeError`), the
 * same under every framework.
 *
 * Each builder method the client sees in the schema (`required`, `maxLength`, `min`) also adds the
 * matching validation rule, so the schema can't promise a check the server skips.
 */
abstract class Field
{
    use CustomComponent, Visibility;

    /** Completes "The Price field must be ...". */
    protected const EXPECTS = '';

    protected array $props = [];

    /** @var list<Rule> in the order the builder methods were called */
    protected array $rules = [];

    private bool $required = false;

    private bool $unique = false;

    /** The model whose column it is, for a form of no model. */
    private ?string $uniqueIn = null;

    /** @var list<string> `unique`'s `where` */
    private array $uniqueWhere = [];

    /** @var (Closure(object): bool)|null */
    private ?Closure $readonly = null;

    /** @var (Closure(array, object): array)|null */
    private ?Closure $sync = null;

    /** @var array<string, string> the parents' form keys => the related column each narrows by (`dependsOn`) */
    private array $dependsOn = [];

    /** @var (Closure(?object): mixed)|null */
    private ?Closure $whenHidden = null;

    /** @var (Closure(object): mixed)|null */
    private ?Closure $valueOf = null;

    /** @var (Closure(object): mixed)|null the default by user (`default` with a closure) */
    private ?Closure $defaultFor = null;

    /** @var array{string, Closure(): string}|null */
    private ?array $hint = null;

    private bool $virtual = false;

    final public function __construct(public readonly string $key) {}

    /** Labelled from its key until `label()` says otherwise (`Label::from`). */
    public static function make(string $key): static
    {
        return (new static($key))->label(Label::from($key));
    }

    public function label(string $label): static
    {
        return $this->prop('label', $label);
    }

    /** A hint shown under the field (`props.helper_text`), such as what format a file must be in: kept out of the label. */
    public function helperText(string $text): static
    {
        return $this->prop('helper_text', $text);
    }

    /**
     * A "?" by the field that opens `title` with the HTML `html` gives, such as a template the app's managers edit:
     * worked out each time the form is sent (`props.hint`), shown as a document of its own that runs no script.
     *
     * @param  Closure(): string  $html
     */
    public function hint(string $title, Closure $html): static
    {
        $this->hint = [$title, $html];

        return $this;
    }

    /** @return array{title: string, html: string}|null */
    public function hintOf(): ?array
    {
        return $this->hint === null ? null : ['title' => $this->hint[0], 'html' => ($this->hint[1])()];
    }

    /** Shows on the form's tab `label` (`props.tab`); `Tab::make` puts several fields on one. */
    public function tab(string $label): static
    {
        return $this->prop('tab', $label);
    }

    /**
     * Never saved: a field that only steers others (`dependsOn`, `visibleWhen`), such as a type that narrows the
     * select after it. Its value comes from `value()`; its own rules still check what is sent.
     */
    public function virtual(): static
    {
        $this->virtual = true;

        return $this;
    }

    public function isVirtual(): bool
    {
        return $this->virtual;
    }

    /** Takes the form's whole width (`props.full_width`), not the column the other fields share: a rich text editor. */
    public function fullWidth(): static
    {
        return $this->prop('full_width', true);
    }

    /** Must be present and not blank, on create and whenever an update sends it. */
    public function required(): static
    {
        $this->required = true;
        $this->rules[] = Rule::required();

        return $this->prop('required', true);
    }

    /**
     * A check of the app's own, after the field's built-in ones; server-only, not in the schema. A closure takes
     * the value and returns the failure's message (`:attribute` reads the label) or null:
     * `->rule(fn (string $slug) => preg_match('/^[a-z0-9-]+$/', $slug) ? null : 'The :attribute may hold a-z, 0-9 and -.')`.
     * A blank value isn't checked: that's `required`'s. With Laravel, `Kabinet\Laravel\Rules::of('alpha_dash')` takes its rules.
     *
     * @param  Closure(mixed): ?string|Rule  $rule
     */
    public function rule(Closure|Rule $rule): static
    {
        $this->rules[] = $rule instanceof Rule ? $rule : Rule::of($rule);

        return $this;
    }

    /**
     * No other record may have this value. Server-only: not in the schema. `model` names whose column
     * it is for a form of no model, such as an action's that creates a record. `where` names other fields
     * of the form: the value is unique among the rows that share their values, such as a code unique
     * within its classifier (`unique(where: ['type_id'])`), as the record holds them after the write.
     *
     * @param  list<string>  $where
     */
    public function unique(?string $model = null, array $where = []): static
    {
        $this->unique = true;
        $this->uniqueIn = $model;
        $this->uniqueWhere = $where;

        return $this;
    }

    /** @return list<string> the fields whose values `unique` is among (`where`) */
    public function uniqueWhere(): array
    {
        return $this->uniqueWhere;
    }

    /**
     * `unique` with `where`, which reads other fields: the message when another row holding the same values of
     * them in the form's `values` has `value`, or null.
     */
    public function takenError(mixed $value, array $values, ?object $record): ?string
    {
        $model = $this->uniqueIn ?? ($record ? $record::class : null);
        $where = array_combine($this->uniqueWhere, array_map(fn (string $key) => $values[$key] ?? null, $this->uniqueWhere));
        if ($model === null || ! Backend::records()->taken($model, $this->key, $value, $record, $where)) {
            return null;
        }

        return Backend::translator()->translate('The :attribute has already been taken.', ['attribute' => $this->labelText()]);
    }

    /** @return list<string> the other fields whose values bound this one's (a date's `minDate` / `maxDate`) */
    public function limitFields(): array
    {
        return [];
    }

    /**
     * The message when `value`, null or of the field's type, is past a bound that may read other fields'
     * `values` (a date's `minDate`), or null.
     */
    public function limitError(mixed $value, array $values): ?string
    {
        return null;
    }

    /**
     * Users for whom `readonly` holds see the field (`props.readonly`) but can't change it, such as
     * `->readonly(fn (User $user) => $user->role !== Role::Editor)`. Their input for it is ignored, not validated.
     *
     * @param  Closure(object): bool  $readonly  takes the user
     */
    public function readonly(Closure $readonly): static
    {
        $this->readonly = $readonly;

        return $this;
    }

    /**
     * Writable on create, read-only after (`props.editable: "create"`): a value chosen once, such as a short link's slug
     * that links already handed out depend on. An update's input for it is ignored, not validated.
     */
    public function createOnly(): static
    {
        return $this->prop('editable', 'create');
    }

    public function isCreateOnly(): bool
    {
        return ($this->props['editable'] ?? null) === 'create';
    }

    public function isReadonlyFor(object $user): bool
    {
        // Fails closed as the other gates do: only a real `false` lets the user write.
        return $this->readonly !== null && ($this->readonly)($user) !== false;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * A state only the server can tell, from the form's values and the user: `rule` may read the
     * database, and returns any of `readonly`, `required` and `value` (what a read-only field stores),
     * such as `['readonly' => true, 'value' => false]`. `on`: the fields whose change changes it
     * (`props.sync_on`); the client asks again when they change. A save applies it too (`Form::states`).
     *
     * @param  list<string>  $on
     * @param  Closure(array<string, mixed>, object): array{readonly?: bool, required?: bool, value?: mixed}  $rule  takes the values and the user
     */
    public function sync(array $on, Closure $rule): static
    {
        $this->sync = $rule;

        return $this->prop('sync_on', $on);
    }

    public function hasSync(): bool
    {
        return $this->sync !== null;
    }

    /** @return list<string> */
    public function syncOn(): array
    {
        return $this->props['sync_on'] ?? [];
    }

    /** What the sync rule says for the form's `values`. */
    public function synced(array $values, object $user): array
    {
        return ($this->sync)($values, $user);
    }

    /**
     * Reads the field's value from `value` (it takes the record) instead of the record's column, such as
     * `CheckboxList::make('tag_ids')->value(fn (Client $client) => $client->tags()->pluck('id')->all())`.
     * Only the read: a save still hands the value to the record under the field's key (a model's mutator).
     *
     * @param  Closure(object): mixed  $value
     */
    public function value(Closure $value): static
    {
        $this->valueOf = $value;

        return $this;
    }

    /** The field's value read by `value`, keyed by the field's key, or nothing when it has none. */
    public function valueOf(object $record): array
    {
        return $this->valueOf === null ? [] : [$this->key => ($this->valueOf)($record)];
    }

    /**
     * The create form's initial value (`props.default`), and what a create stores for a user who may
     * not write the field (hidden or read-only for them): their input is ignored, so the column would
     * otherwise be left to the database. For a user who may write it, `required` still holds.
     * A closure takes the user and gives the value for them, such as what they entered last time.
     */
    public function default(mixed $value): static
    {
        if ($value instanceof Closure) {
            $this->defaultFor = $value;
            unset($this->props['default']);

            return $this;
        }
        $this->defaultFor = null;

        return $this->prop('default', $this->single($value));
    }

    public function hasDefault(): bool
    {
        return $this->defaultFor !== null || array_key_exists('default', $this->props);
    }

    /** Whether the default depends on the user, so only a form `for` a user shows it. */
    public function defaultsByUser(): bool
    {
        return $this->defaultFor !== null;
    }

    /** `user`: whose form it is; a default by user is null without one. */
    public function defaultValue(?object $user = null): mixed
    {
        if ($this->defaultFor === null) {
            return $this->props['default'] ?? null;
        }

        return $user === null ? null : $this->single(($this->defaultFor)($user));
    }

    /** The protocol's `default` is one value: a list or an object would reach no client intact. */
    private function single(mixed $value): mixed
    {
        is_scalar($value) || $value === null || throw new InvalidArgumentException("Field `{$this->key}`: a default is a single value.");

        return $value;
    }

    /**
     * The fields whose values narrow this one's options (`props.depends_on`): the client sends them as
     * `depends[...]`, and a save checks the value against the options they allow. A relationship's options
     * are narrowed by the related column of the same name, or of the name a key maps to:
     * `['to_type_id' => 'type_id']` narrows by `type_id`.
     *
     * @param  array<int|string, string>  $keys  form keys, or form key => related column
     */
    public function dependsOn(array $keys): static
    {
        $this->dependsOn = Dependencies::columns($keys);
        // The protocol has no empty `depends_on`: none is no prop.
        unset($this->props['depends_on']);

        return $keys === [] ? $this : $this->prop('depends_on', array_keys($this->dependsOn));
    }

    /** The parents' values `depends` (`Dependencies::of`) by the related column each narrows. */
    public function byColumn(array $depends): array
    {
        return Dependencies::byColumn($depends, $this->dependsOn);
    }

    /** @return list<string> */
    public function dependencies(): array
    {
        return $this->props['depends_on'] ?? [];
    }

    /**
     * Shows the field only while `expr` holds for the form's values (`props.visible_when`, see `Expr`).
     * While hidden it takes no part in a save: it isn't validated (a hidden `required` can't block one), input
     * for it is ignored and what it holds stays as stored, unless `whenHidden` says what to write.
     */
    public function visibleWhen(array $expr): static
    {
        return $this->prop('visible_when', $expr);
    }

    /**
     * What a save writes to the field while `visibleWhen` hides it: `fn (?object $record) => null` clears what it
     * held (`record`: the one saved; null on create and for a custom source's record). Written as is, unchecked.
     */
    public function whenHidden(Closure $value): static
    {
        $this->whenHidden = $value;

        return $this;
    }

    /** What `whenHidden` writes for `record`, by key: none without it. */
    public function hiddenValue(?object $record): array
    {
        return $this->whenHidden === null ? [] : [$this->key => ($this->whenHidden)($record)];
    }

    /** Whether the field shows for the form's `values`. */
    public function isShownFor(array $values): bool
    {
        return ! isset($this->props['visible_when']) || Expr::evaluate($this->props['visible_when'], $values) === true;
    }

    /**
     * The other fields this one reads: its dependencies and its `visible_when`'s.
     *
     * @return list<string>
     */
    public function reads(): array
    {
        $visibleWhen = isset($this->props['visible_when']) ? Expr::fields($this->props['visible_when']) : [];

        return array_values(array_unique([...$this->dependencies(), ...$visibleWhen]));
    }

    /** The client uploads a file field's value by the component's name. */
    protected function keepsComponent(): bool
    {
        return $this instanceof FileUpload || $this instanceof FileInput;
    }

    /** Whether the field has no behaviour beyond its value's rules: what a repeater's row field must be. */
    public function isPlain(): bool
    {
        return $this->visible === null && $this->readonly === null && ! $this->unique && $this->sync === null
            && ! $this->hasDefault() && $this->dependencies() === [] && ! isset($this->props['visible_when']) && ! $this->isCreateOnly();
    }

    /** The startup check of what only the field knows; `where` names its form in the message. */
    public function validate(string $where): void {}

    /**
     * Whether `value`, which passed the field's own rules, is among the options its parents' values
     * `depends` allow (see `Dependencies::of`). A field without options to narrow accepts anything.
     */
    public function isOptionFor(mixed $value, array $depends, ?object $record, object $user): bool
    {
        return true;
    }

    public function labelText(): string
    {
        return $this->props['label'] ?? $this->key;
    }

    /** `resource` locates endpoints the field's props point at, such as its options. */
    public function schema(string $resource): array
    {
        return $this->componentSchema($this->props);
    }

    /**
     * `required`: required even without `required()`, because a create can't omit a column the model
     * can't fill itself (else the insert fails with a 500 instead of a 422), or a sync rule says so.
     * `user`: whose input this is; only a relationship field depends on who that is.
     *
     * @return list<Rule> checked in order, up to the first that fails (`Validator`)
     */
    public function rules(?object $record, bool $required, object $user): array
    {
        $rules = $required && ! $this->required ? [Rule::required(), ...$this->rules] : $this->rules;
        $model = $this->uniqueIn ?? ($record ? $record::class : null);
        // With `where` it reads other fields' values: the form checks it (`takenError`).
        if ($this->unique && $model !== null && $this->uniqueWhere === []) {
            $rules[] = Rule::of(fn (mixed $value) => Backend::records()->taken($model, $this->key, $value, $record) ? 'The :attribute has already been taken.' : null);
        }

        return $rules;
    }

    /** The value as it's stored, once sent: a field that cleans what it's sent does it here. */
    public function written(mixed $value): mixed
    {
        return $value;
    }

    /** The column's value as the client gets it. */
    public function present(mixed $value): mixed
    {
        return $value;
    }

    /**
     * The field's value, as the client gets it, from a record's values: its own column's, keyed by the
     * field's key, or nothing when the record has no such column. A field over several columns reads them here.
     */
    public function presentFrom(array $values): array
    {
        return array_key_exists($this->key, $values) ? [$this->key => $this->present($values[$this->key])] : [];
    }

    /** The columns a stored value writes: its own, for a field of one column. */
    public function columns(mixed $value): array
    {
        return [$this->key => $value];
    }

    /** The relationship whose options the client fetches, of type `type` for a field over several, or null. */
    public function picker(?string $type): ?Relationship
    {
        return null;
    }

    /**
     * A spreadsheet cell as the value the client would send (an import): a blank cell is null, and
     * text is trimmed, as the API's middleware does to a JSON body. Fields that expect another type
     * convert the cells that spell it and leave the rest for validation to reject.
     */
    public function fromCell(mixed $cell): mixed
    {
        $cell = is_string($cell) ? trim($cell) : $cell;
        if ($cell === null || $cell === '') {
            return null;
        }

        return is_scalar($cell) ? (string) $cell : $cell;
    }

    /** A human message when `value` doesn't fit the column's type, or null when it does. */
    public function typeError(mixed $value, ?object $record, bool $nullable): ?string
    {
        if (($nullable && $value === null) || $this->accepts($value, $record)) {
            return null;
        }

        return Backend::translator()->translate('The :attribute field must be '.static::EXPECTS.'.', ['attribute' => $this->labelText()]);
    }

    /** `record`: the model the field edits, or null for a field of no column, such as an action's. */
    abstract protected function accepts(mixed $value, ?object $record): bool;

    protected function prop(string $name, mixed $value): static
    {
        $this->props[$name] = $value;

        return $this;
    }
}
