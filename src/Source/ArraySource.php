<?php

namespace Kabinet\Source;

use Closure;
use Kabinet\Table\ListQuery;
use Kabinet\Table\Summary;

/**
 * A short list made in memory: `rows` gives every row for the query's filters (which only it
 * understands), and the rest happens here: search, sort, summaries and the page. For a few hundred
 * rows, such as a report grouped in SQL; a long list pages in its own query instead.
 *
 *     public function source(): Lists
 *     {
 *         return ArraySource::of(fn (ListQuery $query) => DB::select('select … group by …', [$query->filter['year'] ?? 2026]));
 *     }
 */
final class ArraySource implements Lists
{
    /** @param  Closure(ListQuery, object): iterable<object|array>  $rows */
    private function __construct(private readonly Closure $rows) {}

    /** @param  Closure(ListQuery, object): iterable<object|array>  $rows  every row for the query's filters; gets the user too */
    public static function of(Closure $rows): self
    {
        return new self($rows);
    }

    public function list(ListQuery $query, object $user): Page
    {
        $rows = [];
        foreach (($this->rows)($query, $user) as $row) {
            $rows[] = is_array($row) ? $row : get_object_vars($row);
        }
        $rows = self::sorted(self::searched($rows, $query), $query);
        $page = $query->perPage === null ? $rows : array_slice($rows, ($query->page - 1) * $query->perPage, $query->perPage);

        return new Page($page, count($rows), self::summaries($rows, $query->summaries));
    }

    /** Rows with `search` in any searchable column, ignoring case. */
    private static function searched(array $rows, ListQuery $query): array
    {
        if ($query->search === null) {
            return $rows;
        }
        $term = mb_strtolower($query->search);

        return array_values(array_filter($rows, function (array $row) use ($query, $term) {
            foreach ($query->searchable as $key) {
                if (is_scalar($row[$key] ?? null) && str_contains(mb_strtolower((string) $row[$key]), $term)) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** Stable, as PHP's sort is: rows with equal values keep the order `rows` gave them. Nulls sort first. */
    private static function sorted(array $rows, ListQuery $query): array
    {
        $key = $query->sortKey();
        if ($key === null) {
            return $rows;
        }
        usort($rows, fn (array $a, array $b) => ($query->descending() ? -1 : 1) * (($a[$key] ?? null) <=> ($b[$key] ?? null)));

        return $rows;
    }

    /** @param  array<string, list<Summary>>  $wanted */
    private static function summaries(array $rows, array $wanted): array
    {
        $all = [];
        foreach ($wanted as $key => $summaries) {
            $numbers = array_values(array_filter(array_column($rows, $key), is_numeric(...)));
            $numbers = array_map(fn ($value) => $value + 0, $numbers);
            foreach ($summaries as $summary) {
                $all[$key][$summary->value] = match (true) {
                    $numbers === [] => null,
                    $summary === Summary::Sum => array_sum($numbers),
                    $summary === Summary::Avg => (float) array_sum($numbers) / count($numbers),
                };
            }
        }

        return $all;
    }
}
