<?php

namespace Kabinet\Infolist;

use Kabinet\Form\RichEditor;

/**
 * HTML, such as a `RichEditor`'s, shown formatted. Cleaned and described (`props.markup`, `props.raw`) as the form's
 * editor with its key, or as an editor with the panel's default markup without one, so only its markup is sent.
 */
class HtmlEntry extends Entry
{
    private ?RichEditor $editor = null;

    /** This entry cleaning as `editor` does (`Infolist::for`). */
    public function cleanedBy(RichEditor $editor): static
    {
        $entry = clone $this;
        $entry->editor = $editor;

        return $entry;
    }

    public function present(mixed $value): mixed
    {
        return $this->editor()->present($value);
    }

    public function schema(): array
    {
        unset($this->props['markup'], $this->props['raw']);
        $this->props = [...$this->props, ...$this->editor()->markupProps()];

        return parent::schema();
    }

    private function editor(): RichEditor
    {
        return $this->editor ??= RichEditor::make($this->key);
    }
}
