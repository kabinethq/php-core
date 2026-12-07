<?php

namespace Kabinet\Metric;

use Closure;

/** One number, such as `fn (Builder $orders) => $orders->count()` (the framework's query); with ranges, also the period before. */
final class ValueMetric extends Metric
{
    /** @param  Closure(object): (int|float|string)  $aggregate */
    private function __construct(string $name, private readonly Closure $aggregate)
    {
        parent::__construct($name);
    }

    public static function make(string $name, Closure $aggregate): self
    {
        return new self($name, $aggregate);
    }

    protected function calculate(object $records, ?int $days): array
    {
        if ($days === null) {
            return ['value' => $this->valueOf($records)];
        }
        $start = self::start($days);
        $before = $this->between($records, $start->modify("-{$days} days"), $start);

        return ['value' => $this->valueOf($this->within($records, $days)), 'previous' => $this->valueOf($before)];
    }

    private function valueOf(object $records): int|float
    {
        return self::number(($this->aggregate)($records));
    }
}
