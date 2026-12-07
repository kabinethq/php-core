<?php

namespace Kabinet\Table;

use Kabinet\Backend;

/** An aggregate shown under a column, computed over the filtered rows (Filament's summaries). */
enum Summary: string
{
    case Sum = 'sum';
    case Avg = 'avg';

    /** Null over no rows. A sum keeps the column's type (int for integers); an average is a float. */
    public function compute(object $query, string $column): int|float|null
    {
        // Postgres returns numeric as a string, so cast.
        $value = Backend::queries()->aggregate($query, $this->value, $column);
        if ($value === null) {
            return null;
        }

        return $this === self::Avg ? (float) $value : $value + 0;
    }
}
