<?php

namespace Kabinet\Table;

/** A number, summarizable. */
class NumberColumn extends Column
{
    /** @var list<Summary> */
    private array $summaries = [];

    /** @var array<string, string|false> */
    private array $labels = [];

    /**
     * Shows `summary` of this column over every filtered row, under the table, named `label`: null for the
     * client's own name, false for the number alone (`33 695`, not `Sum 33 695`).
     */
    public function summarize(Summary $summary, string|false|null $label = null): static
    {
        $this->summaries[] = $summary;
        if ($label !== null) {
            $this->labels[$summary->value] = $label;
            $this->prop('summary_labels', $this->labels);
        }

        return $this->prop('summaries', array_map(fn (Summary $summary) => $summary->value, $this->summaries));
    }

    public function summaries(): array
    {
        return $this->summaries;
    }
}
