<?php

namespace Kabinet\Tests;

use Kabinet\Table\NumberColumn;
use Kabinet\Table\Summary;

final class SummaryLabelTest extends TestCase
{
    public function test_a_summary_takes_the_clients_name_unless_given_one(): void
    {
        $this->assertArrayNotHasKey('summary_labels', NumberColumn::make('price')->summarize(Summary::Sum)->schema()['props']);

        $column = NumberColumn::make('price')->summarize(Summary::Sum, 'Разом')->summarize(Summary::Avg, false);
        $this->assertSame(['sum' => 'Разом', 'avg' => false], $column->schema()['props']['summary_labels']);
    }
}
