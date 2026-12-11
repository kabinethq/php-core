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

    /** @var (Closure(object): ?string)|null */
    private ?Closure $url = null;

    private bool $newTab = true;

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
    /**
     * Makes the value a link to what `url` gives for the record, in a new tab unless `newTab` is false, such as
     * `fn (Client $client) => "mailto:{$client->email}"`: an `http(s)`, `mailto:` or `tel:` address, or one on
     * this site (`/…`). Null: no link for that record.
     *
     * @param  Closure(object): ?string  $url  takes the record
     */
    public function url(Closure $url, bool $newTab = true): static
    {
        $this->url = $url;
        $this->newTab = $newTab;

        return $this;
    }

    /** The link for `record` (`url`), as the client gets it, or null. */
    public function urlOf(object $record): ?array
    {
        $url = $this->url === null ? null : ($this->url)($record);
        if ($url === null) {
            return null;
        }
        preg_match('~^(https?://|mailto:|tel:|/(?!/))~i', $url)
            || throw new \LogicException("`{$this->key}`: a link is an http(s), mailto: or tel: address or one on this site, not \"{$url}\".");

        return ['url' => $url, 'new_tab' => $this->newTab];
    }

    public function displayOf(mixed $value, object $record): ?string
    {
        $text = $this->display === null ? null : ($this->display)($value, $record);

        return $text === null ? null : (string) $text;
    }
}
