<?php

namespace Kabinet\Form;

use Kabinet\Validation\Rule;
use LogicException;

/**
 * A repeater whose rows are of several kinds (`blocks`): a row's `type` names its block, and the
 * block's fields are its other keys. The rows are kept, checked and shown as a repeater's are,
 * each by its own block; a row of a block no longer declared isn't shown.
 */
class Builder extends Repeater
{
    public const NOT_BLOCKS = 'The :attribute field must be a list of blocks.';

    /** @var array<string, BuilderBlock> by name */
    private array $blocks = [];

    /** @param  list<BuilderBlock>  $blocks */
    public function blocks(array $blocks): static
    {
        $this->blocks = array_column(array_map(fn (BuilderBlock $block) => [$block->name, $block], $blocks), 1, 0);

        return $this;
    }

    public function validate(string $where): void
    {
        $fail = fn (string $why) => throw new LogicException("{$where} field `{$this->key}`: {$why}.");
        $this->blocks === [] && $fail('a builder needs `blocks`');
        foreach ($this->blocks as $name => $block) {
            $rows = $block->rows($this->key);
            foreach ($rows->rowFields() as $field) {
                $field->key === 'type' && $fail("block `{$name}` can't have a field `type`: it names the row's block");
            }
            $rows->validate("{$where} block `{$name}`,");
        }
    }

    public function schema(string $resource): array
    {
        $schema = parent::schema($resource);
        unset($schema['props']['fields']);
        $schema['props']['blocks'] = array_values(array_map(fn (BuilderBlock $block) => $block->schema($resource), $this->blocks));

        return $schema;
    }

    /** A list of rows first, then each of a declared block. */
    public function rules(?object $record, bool $required, object $user): array
    {
        $blocks = Rule::of(fn (mixed $rows) => $rows === null || $this->declared($rows) ? null : self::NOT_BLOCKS);
        $rules = parent::rules($record, $required, $user);

        return [$rules[0], $blocks, ...array_slice($rules, 1)];
    }

    public function rowErrors(array $rows, object $user): array
    {
        $errors = [];
        foreach ($rows as $index => $row) {
            $errors += $this->rows($row)->rowErrors([$index => $row], $user);
        }

        return $errors;
    }

    public function store(?array $rows): array
    {
        return array_map(fn (array $row) => ['type' => $row['type'], ...$this->rows($row)->store([$row])[0]], $rows ?? []);
    }

    public function present(mixed $value): mixed
    {
        $rows = is_string($value) ? json_decode($value, true) : $value;
        if (! is_array($rows)) {
            return [];
        }
        $known = array_filter($rows, fn ($row) => is_array($row) && $this->declared([$row]));

        return $this->store(array_values($known));
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function declared(array $rows): bool
    {
        foreach ($rows as $row) {
            if (! is_string($row['type'] ?? null) || ! isset($this->blocks[$row['type']])) {
                return false;
            }
        }

        return true;
    }

    private function rows(array $row): Repeater
    {
        return $this->blocks[$row['type']]->rows($this->key);
    }
}
