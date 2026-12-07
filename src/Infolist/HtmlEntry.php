<?php

namespace Kabinet\Infolist;

use Kabinet\Form\RichEditor;

/** HTML, such as a `RichEditor`'s, shown formatted. Cleaned as that editor's is, so only its markup is sent. */
class HtmlEntry extends Entry
{
    public function present(mixed $value): mixed
    {
        return is_string($value) ? RichEditor::clean($value) : $value;
    }
}
