<?php

namespace Kabinet\Source;

/** One page of a list (`Lists::list`), or every row of an unpaged one. */
final readonly class Page
{
    /**
     * The most rows an unpaged list (`Table::paginated(false)`) shows: one with more is refused (422),
     * never cut short, since a total that silently misses rows is wrong.
     */
    public const LIMIT = 1000;

    /**
     * @param  iterable<object|array>  $records  models, DTOs, or for a source without `Finds` also plain rows (arrays)
     * @param  int|null  $total  rows matching over all pages; null: just these
     * @param  array<string, array<string, int|float|null>>  $summaries  per column, over all pages: `['total' => ['sum' => 1200]]`
     */
    public function __construct(
        public iterable $records,
        public ?int $total = null,
        public array $summaries = [],
    ) {}
}
