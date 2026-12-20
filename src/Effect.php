<?php

namespace Kabinet;

use JsonSerializable;

/**
 * What the client does after an action, such as `return Effect::message('Done.')` from its handler.
 * A record action answers with it as `effect` next to the record, a standalone one as `effect`.
 */
final class Effect implements JsonSerializable
{
    /** Where `download` keeps its files, per user: `downloads/{user}/{id}/{name}` on the panel's disk. */
    public const DOWNLOADS = 'downloads';

    private function __construct(private array $json, private readonly ?string $contents = null) {}

    /** Shows `message` to the user. */
    public static function message(string $message): self
    {
        return new self(['type' => 'message', 'message' => $message]);
    }

    /**
     * Opens `record` of resource `resource`: its view page if it has one, its form otherwise; or its record page
     * `page` (`Resource::recordPages`).
     */
    public static function open(string $resource, object $record, ?string $page = null): self
    {
        return new self(['type' => 'open', 'resource' => $resource, 'record' => Key::of($record), ...($page === null ? [] : ['page' => $page])]);
    }

    /**
     * The browser saves `contents` as file `name`. The panel keeps the file for the user who ran the
     * action, at `…/downloads/{id}`; its type comes from the extension.
     */
    public static function download(string $name, string $contents): self
    {
        // A name is a file name, not a path, and goes into a quoted header; `.` and `..` would name a directory.
        $name = trim(str_replace(['"', '\\', '/'], '', $name));

        return new self(['type' => 'download', 'name' => in_array($name, ['', '.', '..'], true) ? 'download' : $name], $contents);
    }

    /** Puts `values` into the record form that ran the action (`Action::form`), unsaved. */
    public static function fill(array $values): self
    {
        return new self(['type' => 'fill', 'values' => (object) $values]);
    }

    /** Hands `name` with `payload` to the frontend's event bus, for custom components; the standard UI ignores it. */
    public static function event(string $name, ?array $payload = null): self
    {
        return new self(array_filter(['type' => 'event', 'name' => $name, 'payload' => $payload], fn ($value) => $value !== null));
    }

    /** Shows `component` of the frontend's registry with `props` in a dialog, such as `KeyValue` with `['items' => …]`. */
    public static function modal(string $title, string $component, array $props = []): self
    {
        return new self(['type' => 'modal', 'title' => $title, 'component' => $component, 'props' => (object) $props]);
    }

    /**
     * The browser goes to `url`, in a new tab when `newTab`: an `http(s)` address or one on this site (`/…`),
     * such as a preview the app serves itself.
     */
    public static function url(string $url, bool $newTab = false): self
    {
        if (! preg_match('~^(https?://|/(?!/))~i', $url)) {
            throw new \InvalidArgumentException("Effect::url takes an http(s) or same-site address, not \"{$url}\".");
        }

        return new self(array_filter(['type' => 'url', 'url' => $url, 'new_tab' => $newTab ?: null], fn ($value) => $value !== null));
    }

    /** The record is gone: the panel answers a record action that deleted its record with this. */
    public static function deleted(): self
    {
        return new self(['type' => 'deleted']);
    }

    /**
     * Stores a download's file for `user`, who alone may fetch it. `Action::run` calls it, so a handler
     * only says what to download.
     *
     * ponytail: files are kept for good, as exports are; prune old ones when they pile up.
     */
    public function deliverTo(object $user): self
    {
        if ($this->contents !== null && ! isset($this->json['url'])) {
            $id = Key::uuid();
            Backend::files()->put(self::DOWNLOADS.'/'.Backend::access()->id($user)."/{$id}/{$this->json['name']}", $this->contents);
            $this->json['url'] = Backend::url("/downloads/{$id}");
        }

        return $this;
    }

    public function jsonSerialize(): array
    {
        return $this->json;
    }
}
