<?php

namespace Kabinet\Metric;

use Kabinet\Backend;
use LogicException;

/** Records per day of the range (by its column, `created_at` by default): oldest first, today last, empty days as 0. */
final class TrendMetric extends Metric
{
    public static function make(string $name): self
    {
        return new self($name);
    }

    public function validate(string $where): void
    {
        if ($this->ranges === []) {
            throw new LogicException("{$where}: a trend needs `ranges`, its days.");
        }
    }

    protected function calculate(object $records, ?int $days): array
    {
        // ponytail: one count per day, portable across databases; group by the date if ranges grow long.
        $records = $this->within($records, $days);
        $points = [];
        for ($day = self::start($days); count($points) < $days; $day = $day->modify('+1 day')) {
            $count = Backend::queries()->count($this->between($records, $day, $day->modify('+1 day')));
            $points[] = ['label' => $day->format('Y-m-d'), 'value' => $count];
        }

        return ['points' => $points];
    }
}
