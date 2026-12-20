<?php

namespace Kabinet\Infolist;

use Kabinet\Form\Field;
use Kabinet\Form\Form;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\RichEditor;
use Kabinet\Table\Column;
use Kabinet\Table\Table;
use LogicException;

/**
 * The view page's entries: a record read, not edited.
 *
 * An entry shows data the resource's form or table already show, so it is visible only to who sees
 * every one of them: the rule is declared once, on the field or column, and the view page can't leak
 * what the form hides.
 */
final class Infolist
{
    /** @param  list<Entry>  $entries */
    private function __construct(private readonly array $entries) {}

    /** @param  list<Entry>  $entries */
    public static function make(array $entries): self
    {
        return new self($entries);
    }

    /** The entries `user` may see, by their own `visible` and that of the fields and columns of `form` and `table` they show. */
    public function for(object $user, Form $form, Table $table): self
    {
        $shown = array_filter($this->entries, function (Entry $entry) use ($user, $form, $table) {
            $hidden = array_filter(self::sources($entry, $form, $table), fn (Field|Column $source) => ! $source->isVisibleTo($user));

            return $entry->isVisibleTo($user) && $hidden === [];
        });

        return new self(array_values(array_map(fn (Entry $entry) => self::withEditor($entry, $form), $shown)));
    }

    /** An `HtmlEntry` cleans as the form's `RichEditor` with its key does, so the view page keeps what the form keeps. */
    private static function withEditor(Entry $entry, Form $form): Entry
    {
        $field = $form->field($entry->key);

        return $entry instanceof HtmlEntry && $field instanceof RichEditor ? $entry->cleanedBy($field) : $entry;
    }

    public function schema(): array
    {
        return array_map(fn (Entry $entry) => $entry->schema(), $this->entries);
    }

    /**
     * The record's entries' `values`, as a list row has them: a related record `user` may not see,
     * or none, is null; and the entries' text for them (`display`, absent without any). `attributes`:
     * the record's values as its source reads them, so hidden columns never leak.
     */
    public function read(object $record, array $attributes, object $user): array
    {
        $values = [];
        $display = [];
        $urls = [];
        $links = [];
        foreach ($this->entries as $entry) {
            $relationship = $entry->relationship();
            $morph = $entry->morphTo();
            if ($entry->isComputed()) {
                $values[$entry->key] = $entry->compute($record);
            } elseif ($morph) {
                $values[$entry->key] = $morph->title($attributes, $morph->titles([$attributes], $user));
            } elseif ($relationship) {
                $relationship->load($record, $user);
                $values[$entry->key] = $relationship->title($record);
            } elseif (array_key_exists($entry->key, $attributes)) {
                $values[$entry->key] = $entry->present($attributes[$entry->key]);
            } else {
                continue;
            }
            // A computed value or a related title may hold markup too: an HTML entry cleans it whatever made it.
            if ($entry instanceof HtmlEntry && ($entry->isComputed() || $morph || $relationship)) {
                $values[$entry->key] = $entry->present($values[$entry->key]);
            }
            $text = $entry->displayOf($values[$entry->key], $record);
            if ($text !== null) {
                $display[$entry->key] = $text;
            }
            $url = $entry->urlOf($record);
            if ($url !== null) {
                $urls[$entry->key] = $url;
            }
            $link = $entry->linkOf($record, null, $user);
            if ($link !== null) {
                $links[$entry->key] = $link;
            }
        }

        return ['values' => $values, ...array_filter(['display' => $display, 'urls' => $urls, 'links' => $links])];
    }

    /** The startup check: each entry shows what a field or column of the resource shows; `where` names the infolist. */
    public function validate(string $where, Form $form, Table $table): void
    {
        foreach ($this->entries as $entry) {
            if (self::sources($entry, $form, $table) === []) {
                throw new LogicException("{$where} entry `{$entry->key}`: no field or column shows it.");
            }
            $entry->morphTo()?->validate("{$where} entry `{$entry->key}`");
            $entry->validateLink("{$where} entry `{$entry->key}`");
            if ($entry instanceof TableEntry) {
                $entry->validate($where);
            }
        }
    }

    /**
     * The fields and columns that show the same data as `entry`: those with its key, and for a dotted
     * key the relationship field it reads through, such as `customer_id` for `customer.name`.
     *
     * @return list<Field|Column>
     */
    private static function sources(Entry $entry, Form $form, Table $table): array
    {
        $relationship = $entry->relationship()?->name;
        $fields = array_filter($form->fields(), fn (Field $field) => $field->key === $entry->key
            || ($relationship !== null && $field instanceof RelationshipSelect && $field->getRelationship()->name === $relationship));

        return array_values(array_filter([...$fields, $table->column($entry->key)]));
    }
}
