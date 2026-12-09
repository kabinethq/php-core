<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

final class TableToolbarTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::filtersDropdown(false);
        parent::tearDown();
    }

    public function test_searchable_false_hides_the_box_but_the_list_still_searches(): void
    {
        $table = Table::make()->columns([TextColumn::make('name')->searchable()])->searchable(false);

        $this->assertFalse($table->schema('suppliers')['searchable']);
        $this->assertFalse($table->hasSearchBox());
        $this->assertTrue($table->isSearchable());
    }

    public function test_filters_drop_down_as_the_table_says_or_else_as_the_panel_does(): void
    {
        $this->assertArrayNotHasKey('filters_dropdown', Table::make()->schema('suppliers'));
        $this->assertTrue(Table::make()->filtersDropdown()->schema('suppliers')['filters_dropdown']);

        Backend::filtersDropdown(true);
        $this->assertTrue(Table::make()->schema('suppliers')['filters_dropdown']);
        $this->assertArrayNotHasKey('filters_dropdown', Table::make()->filtersDropdown(false)->schema('suppliers'));
    }
}
