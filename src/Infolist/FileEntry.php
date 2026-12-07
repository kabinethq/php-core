<?php

namespace Kabinet\Infolist;

use Closure;
use InvalidArgumentException;
use Kabinet\Protocol;

/** A link to the record's file (`GET …/records/{id}/files/{key}`), shown by its name. */
class FileEntry extends Entry
{
    /** The client builds the file's URL by the built-in component. */
    protected function keepsComponent(): bool
    {
        return true;
    }

    /** The client shows the file by its own name and URL: a text instead would hide the link. */
    public function display(Closure $display): static
    {
        throw new InvalidArgumentException(Protocol::name($this)." `{$this->key}`: a file has no display text.");
    }

    /** A file lives in the record's column: there is nothing to compute. */
    public function computed(Closure $value): static
    {
        throw new InvalidArgumentException(Protocol::name($this)." `{$this->key}`: a file can't be computed.");
    }

    /** The column keeps a path; the client sees the file's name. */
    public function present(mixed $value): mixed
    {
        return $value === null ? null : basename($value);
    }
}
