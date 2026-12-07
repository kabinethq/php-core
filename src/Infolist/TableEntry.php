<?php

namespace Kabinet\Infolist;

use LogicException;

/**
 * A Repeater's rows on the view page, as a small table: one column per entry, keyed by the row's keys,
 * such as `TableEntry::make('lines')->entries([TextEntry::make('product'), …])`. Its value is the
 * rows with those keys only, `[]` when there are none.
 */
class TableEntry extends Entry
{
    /** @var list<TextEntry|NumberEntry|DateEntry|BadgeEntry|BooleanEntry> */
    private array $entries = [];

    /** @param  list<TextEntry|NumberEntry|DateEntry|BadgeEntry|BooleanEntry>  $entries  a row's plain values, by key */
    public function entries(array $entries): static
    {
        foreach ($entries as $entry) {
            $plain = $entry instanceof TextEntry || $entry instanceof NumberEntry || $entry instanceof DateEntry
                || $entry instanceof BadgeEntry || $entry instanceof BooleanEntry;
            if (! $plain) {
                throw new LogicException("Entry `{$this->key}`: a row shows text, number, date, badge and boolean entries only.");
            }
        }
        $this->entries = $entries;

        return $this;
    }

    /** The startup check (`Infolist::validate`): a row shows something. */
    public function validate(string $where): void
    {
        $this->entries === [] && throw new LogicException("{$where} entry `{$this->key}`: no `entries` for its rows.");
    }

    public function present(mixed $value): mixed
    {
        $rows = is_string($value) ? json_decode($value, true) : $value;

        return is_array($rows) ? array_map($this->row(...), array_values($rows)) : [];
    }

    public function schema(): array
    {
        $schema = parent::schema();
        $schema['props']['entries'] = array_map(fn (Entry $entry) => $entry->schema(), $this->entries);

        return $schema;
    }

    private function row(mixed $row): array
    {
        $values = [];
        foreach ($this->entries as $entry) {
            $values[$entry->key] = is_array($row) ? $entry->present($row[$entry->key] ?? null) : null;
        }

        return $values;
    }
}
