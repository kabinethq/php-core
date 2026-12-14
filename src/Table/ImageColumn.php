<?php

namespace Kabinet\Table;

use Closure;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Form\ImageUpload;
use Kabinet\JsonKey;

/**
 * The record's image (`GET …/records/{id}/files/{key}`): the path its column keeps, or the one `computed` gives.
 * A column over the form's own file field reads it as the field does; any other says its `disk`.
 */
class ImageColumn extends Column
{
    /** @var string|Closure(object): ?string|null */
    private string|Closure|null $disk = null;

    private bool $ownDisk = false;

    /**
     * The disk the image is on, as `FileUpload::disk`. Null, the default: the panel's disk.
     *
     * @param  string|Closure(object $record): ?string|null  $disk
     */
    public function disk(string|Closure|null $disk): static
    {
        $this->disk = $disk;
        $this->ownDisk = true;

        return $this;
    }

    /** Whether it finds its file by itself, not as a form's file field with its key does. */
    public function findsItsFile(): bool
    {
        return $this->ownDisk || $this->isComputed();
    }

    /** What serves the image: its disk and headers. */
    public function file(): ImageUpload
    {
        return ImageUpload::make($this->key)->disk($this->disk);
    }

    /** The path of `record`'s image on the disk, or null. */
    public function pathOf(object $record): ?string
    {
        return $this->isComputed() ? parent::compute($record) : JsonKey::read(Backend::records()->stored($record), $this->key);
    }

    /** The client sees the file's name, not where it's kept. */
    public function present(mixed $value): mixed
    {
        return $value === null ? null : basename($value);
    }

    public function compute(object $record): mixed
    {
        return $this->present(parent::compute($record));
    }

    public function display(Closure $display): static
    {
        throw new InvalidArgumentException("ImageColumn `{$this->key}`: an image has no display text.");
    }

    /** The client builds the image's URL by the built-in component. */
    protected function keepsComponent(): bool
    {
        return true;
    }
}
