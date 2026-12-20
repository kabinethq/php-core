<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Http\Response;
use Kabinet\Http\UploadedFile;
use Kabinet\JsonKey;
use Kabinet\Ports\Files;
use Kabinet\Validation\Rule;

/**
 * A record's file. It is uploaded first, on its own (`Files::upload`), then a save names it as
 * `{ upload: "<id>" }`; `null` removes the file. The column keeps the file's path on the field's
 * disk (`disk`, the panel's by default), in its `directory`; the client sees only its name.
 */
class FileUpload extends Field
{
    public const INVALID = 'The upload is not valid.';

    /** @var string|\Closure(object): ?string|null */
    private string|\Closure|null $disk = null;

    private ?string $directory = null;

    private bool $hashedName = false;

    private bool $storesUrl = false;

    /** Whether its files stay on the disk when replaced or their record is deleted for good (`keepFiles`). */
    private bool $keepsFiles = false;

    /** The largest file a field takes unless it says otherwise (`maxSize`): 10 MB. */
    public const MAX_SIZE = 10 * 1024 * 1024;

    public static function make(string $key): static
    {
        return parent::make($key)->maxSize(self::MAX_SIZE);
    }

    /**
     * The file types it takes by extension, such as `['.pdf', '.txt']`, compared without case.
     *
     * @param  list<string>  $extensions
     */
    public function accept(array $extensions): static
    {
        return $this->prop('accept', $extensions);
    }

    /** Without `accept` it would refuse every file: a missing list is the developer's bug. */
    public function validate(string $where): void
    {
        ($this->props['accept'] ?? []) !== [] || throw new \LogicException("{$where} field `{$this->key}`: no `accept()` file types.");
    }

    /**
     * The disk its files are kept on, by the backend's name for it (Laravel: a `filesystems` disk). A closure
     * picks one per record, such as a tenant's; it must pick the same one for a record every time, since the
     * column keeps only the path. Null, the default: the panel's disk.
     *
     * @param  string|\Closure(object $record): ?string|null  $disk
     */
    public function disk(string|\Closure|null $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    /**
     * Where on its disk new files go, such as `dealers/avatars`: each as `<directory>/<upload id>/<its name>`.
     * Null, the default: where the backend keeps uploads. The column keeps the whole path, so files saved
     * before still open from where they are.
     */
    public function directory(?string $directory): static
    {
        $this->directory = $directory === null ? null : trim($directory, '/');

        return $this;
    }

    /**
     * New files are kept under a generated name with the sent one's extension: safe in a public URL as it is, where
     * a sent name may hold `%`, `#` or `?`. The panel shows the generated name too.
     */
    public function hashedName(): static
    {
        $this->hashedName = true;

        return $this;
    }

    /**
     * Its files stay on the disk when a new one replaces them or their record is deleted for good: for files other
     * rows name too (a copied record keeps its path).
     */
    public function keepFiles(): static
    {
        $this->keepsFiles = true;

        return $this;
    }

    /**
     * Also takes a file already on its disk, picked in the panel's file picker (a plugin's media library): saved as
     * `{ url }`, the picked file's URL under the disk's, of a type `accept` names. Such a file is shared, so the field
     * keeps its files (`keepFiles`).
     */
    public function fromMedia(): static
    {
        $this->keepsFiles = true;

        return $this->prop('from_media', true);
    }

    public function keepsFiles(): bool
    {
        return $this->keepsFiles;
    }

    /**
     * The column keeps the file's URL on its disk (`Files::url`), not its path, as older tables do
     * (`https://cdn.example.com/files/authors/x.png`). A stored URL or site path under the disk's URL is read back as
     * that path; any other is shown by name only, with no preview, and is never deleted.
     */
    public function storeUrl(): static
    {
        $this->storesUrl = true;

        return $this;
    }

    /** The name to keep a file sent as `name` under. */
    public function storedName(string $name): string
    {
        return $this->hashedName ? bin2hex(random_bytes(16)).'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION)) : $name;
    }

    /** Where a file named `name` goes when kept as it comes, with no upload id of its own (`RichEditor::attachments`). */
    public function pathFor(string $name): string
    {
        return ltrim("{$this->directory}/{$name}", '/');
    }

    /** The disk of `record`'s file in this field; null: the panel's. */
    public function diskOf(object $record): ?string
    {
        return $this->disk instanceof \Closure ? ($this->disk)($record) : $this->disk;
    }

    /** The files of `record`'s disk for this field. */
    public function files(object $record): Files
    {
        return Backend::files()->on($this->diskOf($record));
    }

    /**
     * The path of `record`'s stored file in this field, or null: also inside a JSON column (`images->cover`), or in a
     * column of its to-one related record (`info.cover`, as `Form::relatedValues` reads it).
     */
    public function pathOf(object $record): ?string
    {
        if (str_contains($this->key, '.')) {
            [$relation, $column] = explode('.', $this->key, 2);
            $stored = JsonKey::read(Backend::records()->stored(Backend::relations()->one($record, $relation)), $column);
        } else {
            $stored = JsonKey::read(Backend::records()->stored($record), $this->key);
        }

        return $this->storesUrl && $stored !== null ? $this->pathIn($stored, $this->files($record)) : $stored;
    }

    /** The disk's path of a stored URL (`storeUrl`): one under the disk's URL, whole or from the site's root. */
    private function pathIn(string $url, Files $files): ?string
    {
        $base = $files->url('');
        foreach ([$base, parse_url($base, PHP_URL_PATH)] as $prefix) {
            if (is_string($prefix) && $prefix !== '' && $prefix !== '/' && str_starts_with($url, $prefix)) {
                return rawurldecode(substr($url, strlen($prefix)));
            }
        }

        return null;
    }

    /** The largest file it takes, in bytes; 10 MB by default. */
    public function maxSize(int $bytes): static
    {
        return $this->prop('max_size', $bytes);
    }

    /** Why `file` can't be uploaded into the field, the first reason only; null when it can. */
    public function refusal(?UploadedFile $file): ?string
    {
        $t = Backend::translator();
        if ($file === null || ! $file->valid) {
            return $t->translate('The file field is required.');
        }
        $accept = $this->props['accept'] ?? [];
        if (! in_array('.'.strtolower($file->extension()), array_map(strtolower(...), $accept), true)) {
            return $t->translate('The file must be a file of type: :values.', ['values' => implode(', ', $accept)]);
        }
        $max = $this->props['max_size'];
        if ($file->size > $max) {
            return $t->translate('The file must not be greater than :max kilobytes.', ['max' => intdiv($max, 1024)]);
        }

        return null;
    }

    /**
     * The headers a stored file is served with: by its extension, as an attachment. Never sniffed,
     * so a text file can't turn into a page.
     */
    public function headers(string $path, Files $files): array
    {
        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'txt' => 'text/plain',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };

        return ['Content-Type' => $type, 'Content-Disposition' => Response::disposition('attachment', basename($path))];
    }

    /** A saved value is `null`, an upload this user made for this field of `record` not yet taken, or (`fromMedia`) a picked file. */
    public function rules(?object $record, bool $required, object $user): array
    {
        return [...parent::rules($record, $required, $user), $this->isUpload($record, $user)];
    }

    /**
     * What an upload for this field of `record` (a new one: any new one) is bound to: the record and the field's
     * key and settings, so a file checked against one field's `accept` and `maxSize` can't go into another.
     */
    public function intentFor(object $record): string
    {
        $records = Backend::records();

        return sha1(json_encode([$record::class, $records->exists($record) ? $records->key($record) : null, $this->key, $this->props]));
    }

    private function isUpload(?object $record, object $user): Rule
    {
        return Rule::of(function (mixed $value) use ($record, $user) {
            if ($record !== null && is_array($value) && array_keys($value) === ['url'] && is_string($value['url']) && isset($this->props['from_media'])) {
                return $this->picked($value['url'], $record) === null ? self::INVALID : null;
            }
            $id = is_array($value) && array_keys($value) === ['upload'] && is_string($value['upload']) ? $value['upload'] : null;

            return $record === null || $id === null || Backend::files()->available($id, $user, $this->intentFor($record)) === null ? self::INVALID : null;
        });
    }

    /**
     * What the column stores for a valid value: the upload's path, which it takes, or null. The file
     * it replaces is deleted once the save commits (a save rolled back still has it), unless it `keepFiles`.
     */
    public function store(?array $value, object $record): ?string
    {
        $files = $this->files($record);
        $path = match (true) {
            $value === null => null,
            isset($value['url']) => $this->picked($value['url'], $record),
            default => $files->take($value['upload'], $this->directory),
        };
        $old = $this->pathOf($record);
        if ($old !== null && $old !== $path && ! $this->keepsFiles) {
            Backend::records()->afterCommit(fn () => $files->delete([$old]));
        }

        return $path !== null && $this->storesUrl ? $files->url($path) : $path;
    }

    /** The disk's path of a picked file's `url` (`fromMedia`): one under the disk's URL that is there, of a type it takes. */
    private function picked(string $url, object $record): ?string
    {
        $files = $this->files($record);
        $path = $this->pathIn($url, $files);
        $extension = '.'.strtolower(pathinfo($path ?? '', PATHINFO_EXTENSION));
        $ok = $path !== null && ! in_array('..', explode('/', $path), true)
            && in_array($extension, array_map(strtolower(...), $this->props['accept'] ?? []), true) && $files->exists($path);

        return $ok ? $path : null;
    }

    /** The client sees the file's name, not where it's kept. */
    public function present(mixed $value): mixed
    {
        return $value === null ? null : basename($value);
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        // The rules checked it.
        return true;
    }
}
