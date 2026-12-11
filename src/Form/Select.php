<?php

namespace Kabinet\Form;

use BackedEnum;
use Kabinet\HasLabel;
use Kabinet\Options;
use Kabinet\Validation\Rule;
use LogicException;

/** One of fixed options, such as an enum's cases. */
class Select extends Field
{
    protected const EXPECTS = 'one of the options';

    /** @var array<string|int, string>|class-string<BackedEnum&HasLabel> */
    private array|string $options = [];

    /**
     * @param  array<string|int, string>|list<array{value: string, label: string, depends?: array<string, list<string>>}>|class-string<BackedEnum&HasLabel>  $options
     *                                                                                                                                                                 value => label, an enum, or options that apply only for some parents' values (`depends`)
     */
    public function options(array|string $options): static
    {
        $this->options = $options;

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
        return [...parent::rules($record, $required, $user), Rule::in(Options::values($this->options))];
    }

    /** An option's `depends` names only the field's dependencies: the client sends no other parent. */
    public function validate(string $where): void
    {
        foreach (array_diff(Options::parents($this->options), $this->dependencies()) as $parent) {
            throw new LogicException("{$where} field `{$this->key}`: an option depends on `{$parent}`, which is not in `depends_on`.");
        }
    }

    public function isOptionFor(mixed $value, array $depends, ?object $record, object $user): bool
    {
        return in_array((string) $value, Options::matching($this->options, $depends), true);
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
