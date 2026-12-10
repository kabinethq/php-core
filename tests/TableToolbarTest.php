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
        Backend::actionsColumn(false);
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

    public function test_rows_get_an_actions_column_as_the_table_says_or_else_as_the_panel_does(): void
    {
        $this->assertArrayNotHasKey('actions_column', Table::make()->schema('suppliers'));
        $this->assertSame(['view', 'edit', 'delete'], Table::make()->actionsColumn()->schema('suppliers')['actions_column']);
        $this->assertSame(['edit'], Table::make()->actionsColumn(['edit'])->schema('suppliers')['actions_column']);

        Backend::actionsColumn(['view']);
        $this->assertSame(['view'], Table::make()->schema('suppliers')['actions_column']);
        $this->assertSame([], Table::make()->actionsColumn([])->schema('suppliers')['actions_column']);
        $this->assertArrayNotHasKey('actions_column', Table::make()->actionsColumn(false)->schema('suppliers'));
    }

    public function test_an_actions_column_shows_only_view_edit_and_delete(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Table::make()->actionsColumn(['view', 'archive']);
    }

    public function test_an_actions_column_may_put_its_buttons_in_the_rows_menu(): void
    {
        $this->assertArrayNotHasKey('actions_menu', Table::make()->actionsColumn()->schema('suppliers'));
        $this->assertTrue(Table::make()->actionsColumn(menu: true)->schema('suppliers')['actions_menu']);
        $this->assertArrayNotHasKey('actions_menu', Table::make()->actionsColumn(false, menu: true)->schema('suppliers'));

        Backend::actionsColumn(true, menu: true);
        $this->assertTrue(Table::make()->schema('suppliers')['actions_menu']);
        $this->assertArrayNotHasKey('actions_menu', Table::make()->actionsColumn(['edit'])->schema('suppliers'));
    }
}
