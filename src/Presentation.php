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

    /** @var (Closure(object): list<array{label: string, url: string}>)|null */
    private ?Closure $links = null;

    /** Null: a text links to the related record by itself (`linksItself`); false: never. */
    private RecordLink|false|null $link = null;

    /** @var array<class-string<Resource>, RecordLink> */
    private array $ownLinks = [];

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

    /**
     * Makes the value a link to what `url` gives for the record, in a new tab unless `newTab` is false, such as
     * `fn (Client $client) => "mailto:{$client->email}"`: an `http(s)`, `mailto:`, `tel:` or `viber:` address, or
     * one on this site (`/…`). Null: no link for that record.
     *
     * @param  Closure(object): ?string  $url  takes the record
     */
    public function url(Closure $url, bool $newTab = true): static
    {
        $this->url = $url;
        $this->newTab = $newTab;

        return $this;
    }

    /**
     * Links shown after the value, each with its label, such as a phone's
     * `fn (Client $client) => [['label' => 'Viber', 'url' => "viber://chat?number={$client->phone}"], …]`: addresses as
     * `url` takes, opened as `url`'s `newTab` says (a new tab by default). An empty list: none for that record.
     *
     * @param  Closure(object): list<array{label: string, url: string}>  $links  takes the record
     */
    public function links(Closure $links): static
    {
        $this->links = $links;

        return $this;
    }

    /** The links for `record` (`url`, `links`), as the client gets them, or null. */
    public function urlOf(object $record): ?array
    {
        $url = $this->url === null ? null : ($this->url)($record);
        $links = $this->links === null ? [] : ($this->links)($record);
        if ($url === null && $links === []) {
            return null;
        }
        $links = array_map(fn (array $link) => ['label' => (string) $link['label'], 'url' => $this->address($link['url'])], $links);

        return array_filter(['url' => $url === null ? null : $this->address($url), 'new_tab' => $this->newTab, 'links' => $links ?: null],
            fn ($value) => $value !== null);
    }

    private function address(string $url): string
    {
        preg_match('~^(https?://|mailto:|tel:|viber:|/(?!/))~i', $url)
            || throw new \LogicException("`{$this->key}`: a link is an http(s), mailto:, tel: or viber: address or one on this site, not \"{$url}\".");

        return $url;
    }

    /**
     * Where the value links to a record, when not as a text does by itself. A `TextColumn` or `TextEntry` through a
     * relation (`client.email`) or of `to` opens the related record as its resource opens its own, when one is
     * registered and the user may `view` the record there. `false`: plain text.
     *
     * `resource` names the resource, such as one of several over the same model; `record` gives the record for any
     * other column (null: no link), such as a computed one. `opens` says where it goes as `Table::opens` does:
     * `view` (the default; a resource without an infolist opens its form), `edit` or a record page's name.
     *
     * @param  class-string<Resource>|false|null  $resource
     * @param  (Closure(object): ?object)|null  $record  takes the row's record; load what it reads in `Table::query`
     */
    public function link(string|false|null $resource = null, ?Closure $record = null, ?string $opens = null): static
    {
        $this->link = $resource === false ? false : new RecordLink($resource, $record, $opens);

        return $this;
    }

    /** The link to another record from `record` for `user` (`RecordLink::of`), or null; `found`: the record `to` names. */
    public function linkOf(object $record, ?object $found, object $user): ?array
    {
        $relationship = $this->relationship();

        return ($this->link ?? $this->ownLink($record, $relationship) ?: null)?->of($record, $relationship, $found, $user);
    }

    /** Whether it links to the related record without `link`. */
    protected function linksItself(): bool
    {
        return false;
    }

    private function ownLink(object $record, ?Relationship $relationship): ?RecordLink
    {
        if (! $this->linksItself() || $relationship === null || $this->url !== null || $this->compute !== null || $this->morph !== null) {
            return null;
        }
        if ($relationship->isReference()) {
            $target = $relationship->target();
            $resource = Scope::isRegistered($target) ? $target::class : null;
        } else {
            $related = $relationship->one($record);
            $resource = $related === null ? null : Scope::resourceOf($related);
        }

        return $resource === null ? null : $this->ownLinks[$resource] ??= new RecordLink($resource, null, null);
    }

    /** The startup check of `link`: something names the record, and `url` doesn't make it a link too. */
    public function validateLink(string $where): void
    {
        if (! $this->link) {
            return;
        }
        $this->url === null || throw new \LogicException("{$where}: either `link` or `url`, not both.");
        $this->link->validate($where, $this->compute === null && $this->morph === null ? $this->relationship() : null);
    }

    /** The text for `value` of `record`, if it has one. */
    public function displayOf(mixed $value, object $record): ?string
    {
        $text = $this->display === null ? null : ($this->display)($value, $record);

        return $text === null ? null : (string) $text;
    }
}
