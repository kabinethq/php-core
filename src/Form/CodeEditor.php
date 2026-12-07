<?php

namespace Kabinet\Form;

use Kabinet\Validation\Rule;

/** Source code or other plain text, kept exactly as typed and shown in a monospace font. */
class CodeEditor extends TextInput
{
    /** Whether the column holds JSON data rather than text (`json()`). */
    private bool $json = false;

    /** What the code is written in, such as `json` or `sql`: a hint for highlighting, not checked. */
    public function language(string $language): static
    {
        return $this->prop('language', $language);
    }

    /**
     * Edits a JSON column (an array cast) as formatted JSON text: the editor shows the decoded value
     * pretty-printed, and what is typed must parse, then is stored decoded.
     */
    public function json(): static
    {
        $this->json = true;
        $this->rules[] = Rule::of(fn (mixed $value) => ! is_string($value) || json_validate($value) ? null : 'The :attribute field must be a valid JSON string.');

        return $this->language('json');
    }

    public function present(mixed $value): mixed
    {
        if (! $this->json || $value === null) {
            return $value;
        }
        $value = is_string($value) ? json_decode($value, true) : $value;

        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function columns(mixed $value): array
    {
        if (! $this->json) {
            return parent::columns($value);
        }

        return [$this->key => is_string($value) && trim($value) !== '' ? json_decode($value, true) : null];
    }
}
