<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use Kabinet\Block;
use Kabinet\Form\FileUpload;
use Kabinet\Form\Form;
use Kabinet\Form\ImageUpload;
use Kabinet\Form\NumberInput;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\Repeater;
use Kabinet\Form\Select;
use Kabinet\Form\TextInput;
use Kabinet\Metric\TrendMetric;
use Kabinet\Metric\ValueMetric;
use Kabinet\Page;
use Kabinet\Kabinet;
use Kabinet\Resource;
use Kabinet\Table\ImageColumn;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use Kabinet\Tests\Fixtures\Products;
use LogicException;

/** Definition mistakes fail the boot with a message that names them, never a request. */
final class BootValidationTest extends TestCase
{
    public function test_a_resource_needs_a_name(): void
    {
        $nameless = new class extends Resource
        {
            public function form(): Form
            {
                return Form::make([]);
            }

            public function table(): Table
            {
                return Table::make();
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no NAME.');

        (new Kabinet)->resource($nameless::class);
    }

    public function test_a_resource_name_is_registered_once(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('NAME `products` is already registered.');

        (new Kabinet)->resource(Products::class)->resource(Products::class);
    }

    public function test_a_resource_form_mode_is_page_modal_or_drawer(): void
    {
        $popup = new class extends Resource
        {
            public const NAME = 'popup';

            public const FORM_MODE = 'popup';

            public function form(): Form
            {
                return Form::make([]);
            }

            public function table(): Table
            {
                return Table::make();
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('FORM_MODE `popup` is not `page`, `modal` or `drawer`.');

        (new Kabinet)->resource($popup::class);
    }

    public function test_a_resource_view_mode_is_page_modal_or_drawer(): void
    {
        $popup = new class extends Resource
        {
            public const NAME = 'popup';

            public const VIEW_MODE = 'popup';

            public function table(): Table
            {
                return Table::make();
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('VIEW_MODE `popup` is not `page`, `modal` or `drawer`.');

        (new Kabinet)->resource($popup::class);
    }

    public function test_a_page_needs_a_name(): void
    {
        $nameless = new class extends Page
        {
            public function layout(): array
            {
                return [];
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has no NAME.');

        (new Kabinet)->page($nameless::class);
    }

    public function test_a_page_name_is_registered_once(): void
    {
        $page = new class extends Page
        {
            public const NAME = 'home';

            public function layout(): array
            {
                return [];
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('NAME `home` is already registered.');

        (new Kabinet)->page($page::class)->page($page::class);
    }

    public function test_a_page_action_is_one_of_action_page(): void
    {
        $page = new class extends Page
        {
            public const NAME = 'tools';

            public function layout(): array
            {
                return [];
            }

            public function actions(): array
            {
                return [Action::standalone('mail', fn () => null)];
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Page `tools` action `mail`: a page's actions are `Action::page`.");

        (new Kabinet)->page($page::class)->validate();
    }

    public function test_a_valid_panel_passes(): void
    {
        $this->validate([
            Block::grid([Block::table('products', id: 'list'), Block::table('products', master: Block::master('list', 'status'))], columns: [4, 8]),
            Block::tabs([Block::tab('All', [Block::table('products', filters: ['status' => 'draft'], actions: ['archive'])])]),
        ]);

        $this->addToAssertionCount(1);
    }

    public function test_grid_columns_are_1_to_12(): void
    {
        $this->expectBlockError('grid `columns` is 1..12');

        $this->validate([Block::grid([Block::table('products')], columns: 13)]);
    }

    public function test_grid_weights_go_one_per_child(): void
    {
        $this->expectBlockError('a grid needs one weight per child');

        $this->validate([Block::grid([Block::table('products')], columns: [6, 6])]);
    }

    public function test_a_grid_inside_tabs_is_checked_too(): void
    {
        $this->expectBlockError('grid weights are 1..12');

        $this->validate([Block::tabs([Block::tab('One', [Block::grid([Block::table('products')], columns: [0])])])]);
    }

    public function test_a_block_names_a_registered_resource(): void
    {
        $this->expectBlockError('no resource `orders` in the panel');

        $this->validate([Block::table('orders')]);
    }

    public function test_a_form_block_belongs_only_on_a_resource_page(): void
    {
        $this->expectBlockError('a `form` block belongs only on a resource\'s create and edit pages');

        $this->validate([Block::form('products')]);
    }

    public function test_a_table_id_is_used_once(): void
    {
        $this->expectBlockError('block id `list` is used twice');

        $this->validate([Block::table('products', id: 'list'), Block::table('products', id: 'list')]);
    }

    public function test_a_master_is_another_table_of_the_page(): void
    {
        $this->expectBlockError('no table `missing` on this page for `master`');

        $this->validate([Block::table('products', master: Block::master('missing', 'status'))]);
    }

    public function test_a_table_is_not_its_own_master(): void
    {
        $this->expectBlockError('a table cannot be its own `master`');

        $this->validate([Block::table('products', id: 'list', master: Block::master('list', 'status'))]);
    }

    public function test_a_master_chain_has_no_cycle(): void
    {
        $this->expectBlockError('the `master` chain through `a` is a cycle');

        $this->validate([
            Block::table('products', id: 'a', master: Block::master('b', 'status')),
            Block::table('products', id: 'b', master: Block::master('a', 'status')),
        ]);
    }

    public function test_a_table_names_only_its_resources_actions(): void
    {
        $this->expectBlockError('no action `ship` in resource `products`');

        $this->validate([Block::table('products', actions: ['ship'])]);
    }

    public function test_a_table_names_only_its_resources_filters(): void
    {
        $this->expectBlockError('no filter `color` in resource `products`');

        $this->validate([Block::table('products', filters: ['color' => 'red'])]);
    }

    public function test_a_metric_block_names_a_registered_metric(): void
    {
        $this->expectBlockError('no metric `revenue` in the panel');

        $this->validate([Block::metric('revenue')]);
    }

    public function test_a_table_page_size_is_1_to_100(): void
    {
        foreach ([0, 101] as $perPage) {
            try {
                Table::make()->perPage($perPage);
                $this->fail("perPage({$perPage}) passed.");
            } catch (LogicException $error) {
                $this->assertSame("A table's `perPage` is 1 to 100, as a client's `per_page` is, not {$perPage}.", $error->getMessage());
            }
        }
    }

    public function test_a_table_refreshes_every_2_seconds_at_most(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("A table's `refresh` is at least 2 seconds, not 1.");

        Table::make()->refresh(1);
    }

    public function test_a_file_field_needs_its_file_types(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Form field `doc`: no `accept()` file types.');

        Form::make([FileUpload::make('doc')])->validateDependencies('Form');
    }

    public function test_a_repeater_needs_fields(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Form field `items`: a repeater needs `fields`.');

        Form::make([Repeater::make('items')])->validateDependencies('Form');
    }

    public function test_a_repeater_row_field_is_a_simple_input(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('row field `doc` must be a TextInput, MarkdownEditor, RichEditor, NumberInput, DatePicker, DateTimePicker, Select or Toggle');

        Form::make([Repeater::make('items')->fields([FileUpload::make('doc')->accept(['.pdf'])])])->validateDependencies('Form');
    }

    public function test_a_repeater_row_field_has_no_behaviour_of_its_own(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("row field `qty` can't be visible, readonly, unique, synced, have a default, depends_on or visible_when");

        Form::make([Repeater::make('items')->fields([NumberInput::make('qty')->default(1)])])->validateDependencies('Form');
    }

    public function test_a_select_option_depends_only_on_declared_parents(): void
    {
        $city = Select::make('city')->options([['value' => 'kyiv', 'label' => 'Kyiv', 'depends' => ['country' => ['ua']]]]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Form field `city`: an option depends on `country`, which is not in `depends_on`.');

        Form::make([TextInput::make('country'), $city])->validateDependencies('Form');
    }

    public function test_a_trend_needs_ranges(): void
    {
        $resource = new class extends Resource
        {
            public const NAME = 'orders';

            public function form(): Form
            {
                return Form::make([]);
            }

            public function table(): Table
            {
                return Table::make();
            }

            public function metrics(): array
            {
                return [TrendMetric::make('orders_per_day')];
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `orders` metric `orders_per_day`: a trend needs `ranges`, its days.');

        (new Kabinet)->resource($resource::class)->validate();
    }

    public function test_a_metric_name_is_registered_once_across_resources(): void
    {
        $resource = new class extends Resource
        {
            public const NAME = 'orders';

            public function form(): Form
            {
                return Form::make([]);
            }

            public function table(): Table
            {
                return Table::make();
            }

            public function metrics(): array
            {
                return [ValueMetric::make('total', fn () => 0), ValueMetric::make('total', fn () => 0)];
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `orders`: metric `total` is already registered.');

        (new Kabinet)->resource($resource::class);
    }

    public function test_a_registration_after_validate_is_checked_on_the_next_one(): void
    {
        $page = new class extends Page
        {
            public const NAME = 'custom';

            public function layout(): array
            {
                return [Block::table('orders')];
            }
        };
        $kabinet = (new Kabinet)->resource(Products::class)->validate();
        $kabinet->page($page::class);

        $this->expectBlockError('no resource `orders` in the panel');

        $kabinet->validate();
    }

    private function expectBlockError(string $why): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Page `custom`: {$why}, in block");
    }

    /** A panel of `Products` and a custom page of `blocks`, validated. */
    private function validate(array $blocks): void
    {
        $page = new class extends Page
        {
            public const NAME = 'custom';

            /** Static: the panel makes the page itself, from its class name. */
            public static array $blocks = [];

            public function layout(): array
            {
                return self::$blocks;
            }
        };
        $page::$blocks = $blocks;

        (new Kabinet)->resource(Products::class)->page($page::class)->validate();
    }

    public function test_a_default_sort_names_a_sortable_column(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`defaultSort` names `name`, which is no sortable column.');

        Table::make()->columns([TextColumn::make('name')])->defaultSort('name', 'desc')->validate('Test', Form::make([]));
    }

    public function test_a_default_sort_direction_is_asc_or_desc(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`asc` or `desc`, not `down`');

        Table::make()->defaultSort('name', 'down');
    }

    public function test_an_image_column_finds_its_own_file_only_without_a_file_field_of_its_key(): void
    {
        $form = Form::make([ImageUpload::make('photo')]);
        Table::make()->columns([ImageColumn::make('photo'), ImageColumn::make('cover')->disk('s3')])->validate('Test', $form);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("column `photo`: the form's file field has this key");

        Table::make()->columns([ImageColumn::make('photo')->disk('s3')])->validate('Test', $form);
    }

    public function test_an_image_column_is_no_related_records(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("column `category.photo`: an image is a file of the record's own column");

        Table::make()->columns([ImageColumn::make('category.photo')])->validate('Test', Form::make([]));
    }

    public function test_a_records_own_fields_pick_no_related_records(): void
    {
        $form = Form::make([])->forRecord(fn (object $record) => [RelationshipSelect::make('supplier_id')->relationship('supplier', 'name')]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('field `supplier_id`: `forRecord` takes no related records to pick');

        $form->of(new \stdClass);
    }
}
