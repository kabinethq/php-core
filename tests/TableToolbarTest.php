<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

final class TableToolbarTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::tables([]);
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
        $menu = fn (Table $table) => $table->schema('suppliers')['ui']['filters']['menu'] ?? null;
        $this->assertNull($menu(Table::make()));
        $this->assertTrue($menu(Table::make()->filtersDropdown()));

        Backend::tables(['filters' => ['menu' => true]]);
        $this->assertTrue($menu(Table::make()));
        $this->assertFalse($menu(Table::make()->filtersDropdown(false)));
    }

    public function test_rows_get_an_actions_column_as_the_table_says_or_else_as_the_panel_does(): void
    {
        $actions = fn (Table $table) => $table->schema('suppliers')['ui']['actions'] ?? null;
        $this->assertSame(['column' => ['view', 'edit', 'delete'], 'menu' => false], $actions(Table::make()));
        $this->assertSame(['edit'], $actions(Table::make()->actionsColumn(['edit']))['column']);

        Backend::tables(['actions' => ['column' => ['view']]]);
        $this->assertSame(['view'], $actions(Table::make())['column']);
        $this->assertSame([], $actions(Table::make()->actionsColumn([]))['column']);
        $this->assertNull($actions(Table::make()->actionsColumn(false)));

        Backend::tables(['actions' => ['column' => false]]);
        $this->assertNull($actions(Table::make()));
        $this->assertSame(['view', 'edit', 'delete'], $actions(Table::make()->actionsColumn())['column']);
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

        Backend::tables(['actions' => ['column' => true, 'menu' => true]]);
        $this->assertTrue($actions(Table::make())['menu']);
        $this->assertFalse($actions(Table::make()->actionsColumn(['edit']))['menu']);
    }

    public function test_the_look_is_the_table_s_own_or_else_the_panel_s(): void
    {
        $ui = fn (Table $table) => $table->schema('suppliers')['ui'];
        // What neither sets is left to the theme.
        $this->assertSame(['search' => false, 'actions' => ['column' => ['view', 'edit', 'delete'], 'menu' => false], 'per_page_options' => [10, 25, 50, 100]], $ui(Table::make()));
        $this->assertSame(['label' => false, 'chips' => false], $ui(Table::make()->filterDisplay(label: false, chips: false))['filters']);
        $this->assertSame('compact', $ui(Table::make()->density('compact'))['density']);
        $this->assertSame(['header' => true, 'column' => true], $ui(Table::make()->sticky(column: true))['sticky']);

        Backend::tables(['per_page' => 25, 'density' => 'compact', 'sticky' => ['header' => true], 'filters' => ['count' => false]]);
        $schema = Table::make()->schema('suppliers');
        $this->assertSame(25, $schema['per_page']);
        $this->assertSame([10, 25, 50, 100], $schema['ui']['per_page_options']);
        $this->assertSame('compact', $schema['ui']['density']);
        $this->assertSame(['header' => true], $schema['ui']['sticky']);
        $this->assertFalse($schema['ui']['filters']['count']);
        // A size of its own joins the panel's.
        $this->assertSame([10, 20, 25, 50, 100], Table::make()->perPage(20)->schema('suppliers')['ui']['per_page_options']);
        $this->assertArrayNotHasKey('per_page_options', Table::make()->paginated(false)->schema('suppliers')['ui']);
    }

    public function test_the_panel_s_page_sizes_and_density_are_checked(): void
    {
        $this->expectException(\LogicException::class);
        Backend::tables(['per_page' => 30]);
    }
}
