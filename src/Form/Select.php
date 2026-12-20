<?php

namespace Kabinet\Form;

use BackedEnum;
use Closure;
use Kabinet\Backend;
use Kabinet\HasLabel;
use Kabinet\Options;
use Kabinet\Validation\Rule;
use LogicException;

/** One of fixed options, such as an enum's cases. */
class Select extends Field
{
    protected const EXPECTS = 'one of the options';

    /** @var array<string|int, string>|class-string<BackedEnum&HasLabel>|Closure */
    private array|string|Closure $options = [];

    private bool $keepCurrent = false;

    /**
     * value => label, an enum, options that apply only for some parents' values (`depends`), or a closure that
     * returns any of these: read on each request that needs them, for options from the database.
     *
     * @param  array<string|int, string>|list<array{value: string, label: string, depends?: array<string, list<string>>}>|class-string<BackedEnum&HasLabel>|Closure(): array  $options
     */
    public function options(array|string|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * A saved record's value stays valid though it is no longer an option, such as a gift since deleted: the record
     * saves with it unchanged, and the client shows the value as it is.
     */
    public function keepCurrent(): static
    {
        $this->keepCurrent = true;

        return $this;
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        $schema['props']['options'] = Options::schema($this->options);

        return $schema;
    }

    public function rules(?object $record, bool $required, object $user): array
    {
        return [...parent::rules($record, $required, $user), Rule::in([...Options::values($this->options), ...$this->current($record)])];
    }

    /** An option's `depends` names only the field's dependencies: the client sends no other parent. A closure's
     * options aren't read at boot, so they go unchecked. */
    public function validate(string $where): void
    {
        if ($this->options instanceof Closure) {
            return;
        }
        foreach (array_diff(Options::parents($this->options), $this->dependencies()) as $parent) {
            throw new LogicException("{$where} field `{$this->key}`: an option depends on `{$parent}`, which is not in `depends_on`.");
        }
    }

    public function isOptionFor(mixed $value, array $depends, ?object $record, object $user): bool
    {
        return in_array((string) $value, [...Options::matching($this->options, $depends), ...$this->current($record)], true);
    }

    /** With `keepCurrent`, the saved record's value as an option's value. */
    private function current(?object $record): array
    {
        if (! $this->keepCurrent || $record === null || ! Backend::records()->exists($record)) {
            return [];
        }
        $value = Options::value(Backend::records()->get($record, $this->key));

        return is_string($value) ? [$value] : [];
    }

    /** The `in` rule has passed, so only its loose matches remain to reject: `7` for `"7"` is fine, `true` isn't. */
    protected function accepts(mixed $value, ?object $record): bool
    {
        return is_string($value) || is_int($value);
    }

    public function present(mixed $value): mixed
    {
        return Options::value(parent::present($value));
    }
}
