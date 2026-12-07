<?php

namespace Kabinet;

use LogicException;

/**
 * A morph-to relationship over two columns, `{key}_type` and `{key}_id`: a record of one of several resources,
 * each found through its resource as the user sees it there (`Relationship::to`). The type column holds how the
 * framework names the model (`Relations::morphType`); the client only sees the resource's name.
 *
 * One `Morph` backs the field (`MorphToSelect`), the column and the entry (`morph`), so all agree on the types.
 *
 * ponytail: the columns follow Laravel's `morphs()` naming; take them as arguments when an app names them otherwise.
 */
final class Morph
{
    /** @var array<string, array{relationship: Relationship, morph: string, label: string}> by resource name */
    private array $types = [];

    /** @param  array<class-string<Resource>, string>  $types  each resource, with the column people know its records by */
    public function __construct(public readonly string $key, array $types)
    {
        foreach ($types as $resource => $title) {
            if ($resource::MODEL === '') {
                throw new LogicException("`{$key}`: `{$resource}` has no model to store as a morph type.");
            }
            $this->types[$resource::NAME] = [
                'relationship' => Relationship::to($resource, $title),
                'morph' => Backend::relations()->morphType($resource::MODEL),
                'label' => $resource::label(),
            ];
        }
    }

    /** The startup check: some type, each one's resource finding records by key. */
    public function validate(string $where): void
    {
        if ($this->types === []) {
            throw new LogicException("{$where}: a morph-to needs `types`.");
        }
        foreach ($this->types as $type) {
            $type['relationship']->validate($where);
        }
    }

    /** @return array<string, string> each type's label, by resource name */
    public function labels(): array
    {
        return array_map(fn (array $type) => $type['label'], $this->types);
    }

    public function offers(string $type): bool
    {
        return isset($this->types[$type]);
    }

    public function relationship(string $type): ?Relationship
    {
        return $this->types[$type]['relationship'] ?? null;
    }

    /** Whether `values` (a record's, as its source reads them) hold the two columns at all. */
    public function isIn(array $values): bool
    {
        return array_key_exists("{$this->key}_type", $values);
    }

    /**
     * The `{type, key}` a record's `values` name, or null: none, or a type it doesn't offer, which the user can't see.
     *
     * @return array{type: string, key: string}|null
     */
    public function of(array $values): ?array
    {
        $morph = $values["{$this->key}_type"] ?? null;
        $id = $values["{$this->key}_id"] ?? null;
        foreach ($this->types as $name => $type) {
            if ($id !== null && $morph === $type['morph']) {
                return ['type' => $name, 'key' => (string) $id];
            }
        }

        return null;
    }

    /** The two columns a value `{type, key}` (an offered type), or null, writes. */
    public function columns(?array $value): array
    {
        return [
            "{$this->key}_type" => $value === null ? null : $this->types[$value['type']]['morph'],
            "{$this->key}_id" => $value['key'] ?? null,
        ];
    }

    /**
     * The titles of the records `rows` (records' values) name, among those `user` may see, by type and key:
     * one `findMany` per type for all of them (`title` reads a row's).
     *
     * @param  list<array>  $rows
     * @return array<string, array<string, mixed>>
     */
    public function titles(array $rows, object $user): array
    {
        $named = array_filter(array_map($this->of(...), $rows));
        $titles = [];
        foreach ($this->types as $name => $type) {
            $keys = array_values(array_unique(array_column(array_filter($named, fn (array $one) => $one['type'] === $name), 'key')));
            $titles[$name] = $type['relationship']->titles($keys, $user);
        }

        return $titles;
    }

    /** The title of the record `values` names among `titles` (`titles`), or null: none, or one the user can't see. */
    public function title(array $values, array $titles): mixed
    {
        $one = $this->of($values);

        return $one === null ? null : $titles[$one['type']][$one['key']] ?? null;
    }
}
