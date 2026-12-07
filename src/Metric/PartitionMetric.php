<?php

namespace Kabinet\Metric;

use BackedEnum;
use Kabinet\Backend;
use Kabinet\HasLabel;
use Kabinet\Options;

/** How many records have each of a column's options: a slice per option, in their order, empty ones too. */
final class PartitionMetric extends Metric
{
    /** @param  array<string|int, string>|class-string<BackedEnum&HasLabel>  $options */
    private function __construct(string $name, private readonly string $by, private readonly array|string $options)
    {
        parent::__construct($name);
    }

    /** @param  array<string|int, string>|class-string<BackedEnum&HasLabel>  $options */
    public static function make(string $name, string $by, array|string $options): self
    {
        return new self($name, $by, $options);
    }

    protected function calculate(object $records, ?int $days): array
    {
        $records = $days === null ? $records : $this->within($records, $days);
        $counts = Backend::queries()->countBy($records, $this->by);

        return ['slices' => array_map(
            fn (array $option) => ['key' => $option['value'], 'label' => $option['label'], 'value' => (int) ($counts[$option['value']] ?? 0)],
            Options::schema($this->options),
        )];
    }
}
