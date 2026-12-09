<?php

namespace Kabinet\Tests;

use Kabinet\Form\Form;
use Kabinet\Table\BooleanFilter;
use Kabinet\Table\ListQuery;
use Kabinet\Table\RangeFilter;
use Kabinet\Table\SelectFilter;
use Kabinet\Table\Table;
use LogicException;

final class FilterDefaultTest extends TestCase
{
    private function table(): Table
    {
        return Table::make()->filters([
            SelectFilter::make('year')->options(['2025' => '2025', '2026' => '2026'])->default(fn () => 2026)->required(),
            BooleanFilter::make('paid')->default(true),
            RangeFilter::make('total')->default(['min' => 5, 'max' => null]),
        ]);
    }

    public function test_the_schema_says_the_default_as_the_client_sends_it(): void
    {
        [$year, $paid, $total] = $this->table()->schema('report')['filters'];
        $this->assertSame(['label' => 'Year', 'default' => '2026', 'required' => true], array_diff_key($year['props'], ['options' => 1]));
        $this->assertSame(['label' => 'Paid', 'default' => 'true'], $paid['props']);
        $this->assertSame(['label' => 'Total', 'default' => ['min' => '5']], $total['props']);
    }

    public function test_a_required_filter_without_a_value_takes_its_default(): void
    {
        $user = new \stdClass;
        $this->assertSame(['year' => '2026'], $this->table()->resolve(new ListQuery, $user)->filter, 'only the required one');
        $this->assertSame(['year' => '2026'], $this->table()->resolve(new ListQuery(filter: ['year' => null]), $user)->filter, 'blank, too');
        $this->assertSame(['year' => '2025'], $this->table()->resolve(new ListQuery(filter: ['year' => '2025']), $user)->filter);
    }

    public function test_a_required_filter_needs_a_default(): void
    {
        $this->expectException(LogicException::class);
        Table::make()->filters([SelectFilter::make('year')->options(['2026' => '2026'])->required()])->validate('Report', Form::make([]));
    }
}
