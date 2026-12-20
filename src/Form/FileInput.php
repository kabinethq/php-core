<?php

namespace Kabinet\Form;

use Kabinet\Backend;
use Kabinet\Http\UploadedFile;
use Kabinet\Validation\Rule;

/**
 * A file the user uploads, for an action's form. The client uploads it first (`POST …/uploads`, the action's
 * field as the intent) and sends `{ upload }`; the handler gets the file's path on the panel's disk, queued or not.
 * An upload nobody ran is pruned with the others.
 */
class FileInput extends Field
{
    protected const EXPECTS = 'a file';

    /** The largest file it takes (`maxSize`); the protocol has no prop for it, so only the server checks. */
    private int $maxSize = FileUpload::MAX_SIZE;

    /** What an upload for this field of the action at `scope` (`resources/products/actions/import`) is bound to. */
    public function intentFor(string $scope): string
    {
        return sha1(json_encode([$scope, $this->key, $this->props, $this->maxSize]));
    }

    /** Why the upload endpoint refuses `file` for this field, the first reason only; null when it takes it. */
    public function refusal(?UploadedFile $file): ?string
    {
        $t = Backend::translator();
        if ($file === null || ! $file->valid) {
            return $t->translate('The file field is required.');
        }
        $accept = $this->props['accept'] ?? [];
        if ($accept !== [] && ! in_array('.'.strtolower($file->extension()), array_map(fn (string $type) => '.'.ltrim(strtolower($type), '.'), $accept), true)) {
            return $t->translate('The file must be a file of type: :values.', ['values' => implode(', ', $accept)]);
        }
        if ($file->size > $this->maxSize) {
            return $t->translate('The file must not be greater than :max kilobytes.', ['max' => intdiv($this->maxSize, 1024)]);
        }

        return null;
    }

    /** The largest file it takes, in bytes; 10 MB by default. */
    public function maxSize(int $bytes): static
    {
        $this->maxSize = $bytes;

        return $this;
    }

    /**
     * The file types it takes by extension, such as `['.csv', '.xlsx']`: the browser's file picker
     * offers only those, and the server refuses any other.
     *
     * @param  list<string>  $extensions
     */
    public function accept(array $extensions): static
    {
        $this->rules[] = $this->ofType(array_map(fn (string $extension) => ltrim(strtolower($extension), '.'), $extensions));

        return $this->prop('accept', $extensions);
    }

    /**
     * By the name's extension, as the spec says the type is told: guessing from the content takes a
     * CSV for plain text.
     *
     * @param  list<string>  $types
     */
    private function ofType(array $types): Rule
    {
        return Rule::of(fn (mixed $value) => $value instanceof UploadedFile && ! in_array(strtolower($value->extension()), $types, true)
            ? 'The :attribute field must be a file of type: :values.'
            : null, ['values' => implode(', ', $types)]);
    }

    protected function accepts(mixed $value, ?object $record): bool
    {
        return $value instanceof UploadedFile;
    }

    public function rules(?object $record, bool $required, object $user): array
    {
        $tooBig = Rule::of(fn (mixed $value) => $value instanceof UploadedFile && $value->size > $this->maxSize
            ? 'The :attribute field must not be greater than :max kilobytes.'
            : null, ['max' => intdiv($this->maxSize, 1024)]);

        return [...parent::rules($record, $required, $user), $tooBig];
    }
}
