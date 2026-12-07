<?php

namespace Kabinet;

use Closure;

/**
 * What a column or an entry shows for a record: its value, worked out by the app for a computed one
 * (`computed`), and the server's text for it (`display`). Shared, so rows and the view page treat both alike.
 */
trait Presentation
{
    /** @var (Closure(mixed, object): ?string)|null */
    private ?Closure $display = null;

    /** @var (Closure(object): mixed)|null */
    private ?Closure $compute = null;

    private ?Morph $morph = null;

    /**
     * The server's text for the value (`display`), which the client shows instead of it, such as
     * `fn (int $quantity) => $quantity === 0 ? 'Out of stock' : "{$quantity} in stock"`. The value itself
     * stays in the row: sorting, summaries, filters, search and export use it.
     *
     * @param  Closure(mixed, object): ?string  $display  takes the value as the row carries it and the record; null: no text
     */
    public function display(Closure $display): static
    {
        $this->display = $display;

        return $this;
    }

    /**
     * Worked out per record instead of read from a column of its own, only for list rows and the view
     * page. With no column to query it can't be sorted, searched, summarized or filtered: the panel's
     * boot check refuses that.
     *
     * @param  Closure(object): (string|int|float|bool|null)  $value  takes the record
     */
    public function computed(Closure $value): static
    {
        $this->compute = $value;

        return $this;
    }

    /**
     * Shows the record a morph-to names (`{key}_type`, `{key}_id`, as `MorphToSelect` stores it) by its title, such as
     * `TextColumn::make('referrer')->morph([CustomerResource::class => 'name', SupplierResource::class => 'name'])`:
     * one `findMany` per type for a whole list. Like a computed value, it can't be sorted, searched or summarized.
     *
     * @param  array<class-string<Resource>, string>  $types
     */
    public function morph(array $types): static
    {
        $this->morph = new Morph($this->key, $types);

        return $this;
    }

    public function morphTo(): ?Morph
    {
        return $this->morph;
    }

    public function isComputed(): bool
    {
        return $this->compute !== null;
    }

    public function compute(object $record): mixed
    {
        return ($this->compute)($record);
    }

    /** The text for `value` of `record`, if it has one. */
    public function displayOf(mixed $value, object $record): ?string
    {
        $text = $this->display === null ? null : ($this->display)($value, $record);

        return $text === null ? null : (string) $text;
    }
}
