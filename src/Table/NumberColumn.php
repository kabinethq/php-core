<?php

namespace Kabinet\Table;

/** A number, summarizable. */
class NumberColumn extends Column
{
    /** @var list<Summary> */
    private array $summaries = [];

    /** Shows `summary` of this column over every filtered row, under the table. */
    public function summarize(Summary $summary): static
    {
        $this->summaries[] = $summary;

        return $this->prop('summaries', array_map(fn (Summary $summary) => $summary->value, $this->summaries));
    }

    public function summaries(): array
    {
        return $this->summaries;
    }
}
