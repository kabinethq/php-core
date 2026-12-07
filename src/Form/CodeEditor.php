<?php

namespace Kabinet\Form;

/** Source code or other plain text, kept exactly as typed and shown in a monospace font. */
class CodeEditor extends TextInput
{
    /** What the code is written in, such as `json` or `sql`: a hint for highlighting, not checked. */
    public function language(string $language): static
    {
        return $this->prop('language', $language);
    }
}
