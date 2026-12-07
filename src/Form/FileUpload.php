<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Http\Response;
use Kabinet\Http\UploadedFile;
use Kabinet\Validation\Rule;

/**
 * A record's file. It is uploaded first, on its own (`Files::upload`), then a save names it as
 * `{ upload: "<id>" }`; `null` removes the file. The column keeps the file's path on the panel's
 * disk, the client sees only its name.
 */
class FileUpload extends Field
{
    public const INVALID = 'The upload is not valid.';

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
    public function headers(string $path): array
    {
        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'txt' => 'text/plain',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };

        return ['Content-Type' => $type, 'Content-Disposition' => Response::disposition('attachment', basename($path))];
    }

    /** A saved value is `null` or an upload this user made for this field of `record`, not yet taken. */
    public function rules(?object $record, bool $required, object $user): array
    {
        return [...parent::rules($record, $required, $user), $this->isUpload($record, $user)];
    }

    private function isUpload(?object $record, object $user): Rule
    {
        return Rule::of(function (mixed $value) use ($record, $user) {
            $id = is_array($value) && array_keys($value) === ['upload'] && is_string($value['upload']) ? $value['upload'] : null;

            return $record === null || $id === null || ! Backend::files()->available($id, $user, $record, $this->key) ? self::INVALID : null;
        });
    }

    /**
     * What the column stores for a valid value: the upload's path, which it takes, or null. The file
     * it replaces is deleted once the save commits: a save rolled back still has it.
     */
    public function store(?array $value, object $record): ?string
    {
        $path = $value === null ? null : Backend::files()->take($value['upload']);
        $old = Backend::records()->stored($record)[$this->key] ?? null;
        if ($old !== null && $old !== $path) {
            Backend::records()->afterCommit(fn () => Backend::files()->delete([$old]));
        }

        return $path;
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
