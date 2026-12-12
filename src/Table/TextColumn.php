<?php

namespace Kabinet\Table;

/** Text, searchable. A related record's links to that record (`Presentation::link`). */
class TextColumn extends Column
{
    private bool $searchable = false;

    /** Includes this column in the table's search box (case-insensitive substring). */
    public function searchable(): static
    {
        $this->searchable = true;

        return $this->prop('searchable', true);
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    protected function linksItself(): bool
    {
        return true;
    }
}
