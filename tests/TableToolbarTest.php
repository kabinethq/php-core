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

        $this->assertFalse($table->schema('suppliers')['ui']['search']);
        $this->assertFalse($table->hasSearchBox());
        $this->assertTrue($table->isSearchable());
    }

    public function test_filters_drop_down_as_the_table_says_or_else_as_the_panel_does(): void
    {
        $menu = fn (Table $table) => $table->schema('suppliers')['ui']['filters']['menu'];
        $this->assertFalse($menu(Table::make()));
        $this->assertTrue($menu(Table::make()->filtersDropdown()));

        Backend::filtersDropdown(true);
        $this->assertTrue($menu(Table::make()));
        $this->assertFalse($menu(Table::make()->filtersDropdown(false)));
    }

    public function test_rows_get_an_actions_column_as_the_table_says_or_else_as_the_panel_does(): void
    {
        $actions = fn (Table $table) => $table->schema('suppliers')['ui']['actions'] ?? null;
        $this->assertNull($actions(Table::make()));
        $this->assertSame(['view', 'edit', 'delete'], $actions(Table::make()->actionsColumn())['column']);
        $this->assertSame(['edit'], $actions(Table::make()->actionsColumn(['edit']))['column']);

        Backend::actionsColumn(['view']);
        $this->assertSame(['view'], $actions(Table::make())['column']);
        $this->assertSame([], $actions(Table::make()->actionsColumn([]))['column']);
        $this->assertNull($actions(Table::make()->actionsColumn(false)));
    }

    public function test_an_actions_column_shows_only_view_edit_and_delete(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Table::make()->actionsColumn(['view', 'archive']);
    }

    public function test_an_actions_column_may_put_its_buttons_in_the_rows_menu(): void
    {
        $actions = fn (Table $table) => $table->schema('suppliers')['ui']['actions'] ?? null;
        $this->assertFalse($actions(Table::make()->actionsColumn())['menu']);
        $this->assertTrue($actions(Table::make()->actionsColumn(menu: true))['menu']);
        $this->assertNull($actions(Table::make()->actionsColumn(false, menu: true)));

        Backend::actionsColumn(true, menu: true);
        $this->assertTrue($actions(Table::make())['menu']);
        $this->assertFalse($actions(Table::make()->actionsColumn(['edit']))['menu']);
    }
}
