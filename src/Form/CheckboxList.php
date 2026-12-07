<?php

namespace Kabinet\Form;

use BackedEnum;
use Closure;
use Kabinet\HasLabel;
use Kabinet\Options;

/**
 * Several of fixed options, ticked, such as a role's permissions. Its value is a list of the ticked options' values,
 * in the options' order; an option's `group` puts it under a heading with the others of that group.
 */
class CheckboxList extends Field
{
    protected const EXPECTS = 'a list of the options';

    /** @var array<string|int, string>|list<array{value: string, label: string, group?: string}>|class-string<BackedEnum&HasLabel>|Closure */
    private array|string|Closure $options = [];

    /**
     * value => label, an enum, options with a `group`, or a closure that returns any of these: read on each
     * request, for options from the database.
     *
     * @param  array<string|int, string>|list<array{value: string, label: string, group?: string}>|class-string<BackedEnum&HasLabel>|Closure(): array  $options
     */
    public function options(array|string|Closure $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        $schema['props']['options'] = $this->optionList();

        return $schema;
    }

    /** Null, as a column nobody ticked yet may hold, is none ticked. A JSON column the model doesn't cast comes as text. */
    public function present(mixed $value): mixed
    {
        $ticked = is_string($value) ? json_decode($value, true) : $value;

        return is_array($ticked) ? array_values(array_map('strval', $ticked)) : [];
    }

    /** Valid ticks as the column keeps them: in the options' order, whatever order they came in. */
    public function store(?array $ticked): ?array
    {
        return $ticked === null ? null : array_values(array_intersect(array_column($this->optionList(), 'value'), $ticked));
    }

    /** The cell's text as JSON, as an export writes the list; text that isn't JSON stays text, for "must be a list". */
    public function fromCell(mixed $cell): mixed
    {
        $value = parent::fromCell($cell);
        $ticked = is_string($value) ? json_decode($value, true) : null;

        return is_array($ticked) ? $ticked : $value;
    }

    /** A JSON list of option values, each once. */
    protected function accepts(mixed $value, ?object $record): bool
    {
        if (! is_array($value) || ! array_is_list($value) || count(array_filter($value, 'is_string')) !== count($value)) {
            return false;
        }

        return array_diff($value, array_column($this->optionList(), 'value')) === [] && count(array_unique($value)) === count($value);
    }

    private function optionList(): array
    {
        return Options::schema($this->options instanceof Closure ? ($this->options)() : $this->options);
    }
}
