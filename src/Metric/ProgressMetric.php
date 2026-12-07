<?php

namespace Kabinet\Metric;

use Closure;

/** A number towards a fixed target, such as the stock against a goal. */
final class ProgressMetric extends Metric
{
    /** @param  Closure(object): (int|float|string)  $aggregate  takes the records' query */
    private function __construct(string $name, private readonly Closure $aggregate, private readonly int|float $target)
    {
        parent::__construct($name);
    }

    public static function make(string $name, Closure $aggregate, int|float $target): self
    {
        return new self($name, $aggregate, $target);
    }

    protected function calculate(object $records, ?int $days): array
    {
        $records = $days === null ? $records : $this->within($records, $days);

        return ['value' => self::number(($this->aggregate)($records)), 'target' => $this->target];
    }
}
