<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use Kabinet\Block;
use Kabinet\Extension;
use Kabinet\Form\Field;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Http\Api;
use Kabinet\Http\Request;
use Kabinet\Kabinet;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use Kabinet\Tests\Fixtures\Products;
use LogicException;

/** Modules add to a resource they don't own; it places what they add, or it goes last. */
final class ExtensionTest extends TestCase
{
    public function test_what_modules_add_goes_last_whether_they_extend_before_or_after_registration(): void
    {
        $kabinet = (new Kabinet)
            ->extend(Products::class, fn (Extension $e) => $e->fields(TextInput::make('sip'))->columns(TextColumn::make('sip')))
            ->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->fields(TextInput::make('plan'))->actions(Action::record('call', fn () => null)))
            ->validate();
        $products = $kabinet->registeredResource('products');

        $this->assertSame(['name', 'sip', 'plan'], self::keys($products->extendedForm()->for($this->user)->fields()));
        $this->assertSame(['name', 'sip'], $products->extendedTable()->columnKeys());
        $this->assertSame(['archive', 'call'], array_map(fn (Action $action) => $action->name, $products->allActions()));
        // The resource's own definition stays its own.
        $this->assertSame(['name'], self::keys($products->form()->fields()));
    }

    public function test_the_resource_places_them_where_it_wants(): void
    {
        $kabinet = (new Kabinet)
            ->resource(Placing::class)
            ->extend(Placing::class, fn (Extension $e) => $e->fields(TextInput::make('sip'))->columns(TextColumn::make('sip')))
            ->validate();
        $placing = $kabinet->registeredResource('placing');

        $this->assertSame(['name', 'sip', 'notes'], self::keys($placing->extendedForm()->fields()));
        $this->assertSame(['sip', 'name'], $placing->extendedTable()->columnKeys());
    }

    public function test_an_added_field_passes_the_same_access_checks(): void
    {
        $kabinet = (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->fields(TextInput::make('plan')->visible(fn (object $user) => $user->id === 1)));

        $this->assertSame(['name'], self::keys($kabinet->registeredResource('products')->extendedForm()->for($this->user)->fields()));
    }

    public function test_a_resource_never_registered_may_be_extended(): void
    {
        $this->expectNotToPerformAssertions();

        (new Kabinet)->extend(Placing::class, fn (Extension $e) => $e->fields(TextInput::make('sip')))->validate();
    }

    public function test_a_clash_with_the_resource_s_own_fails_the_boot_naming_the_module(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `products` form field `name` is there twice; `'.self::class.'` adds it by `Kabinet::extend`.');

        (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->fields(TextInput::make('name')))
            ->validate();
    }

    public function test_two_modules_adding_one_action_clash(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `products` action `call` is there twice');

        (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->actions(Action::record('call', fn () => null)))
            ->extend(Products::class, fn (Extension $e) => $e->actions(Action::record('call', fn () => null)))
            ->validate();
    }

    public function test_added_blocks_go_last_on_their_page(): void
    {
        $kabinet = (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->blocks('edit', Block::table('products', id: 'more')))
            ->validate();
        $pages = $kabinet->registeredResource('products')->extendedPages();

        $this->assertSame([Block::form('products'), Block::table('products', id: 'more')], $pages['edit']);
        $this->assertSame([Block::form('products')], $pages['create']);
    }

    public function test_a_block_for_a_page_the_resource_lacks_fails_the_boot(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `products` has no page `view`; `'.self::class.'` adds a block to it by `Kabinet::extend`.');

        (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->blocks('view', Block::table('products')))
            ->validate();
    }

    public function test_an_added_relation_already_on_the_page_fails_the_boot(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `products` page `edit` relation `parts` is there twice; `'.self::class.'` adds it by `Kabinet::extend`.');

        (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->blocks('edit', Block::relation('parts', 'products')))
            ->extend(Products::class, fn (Extension $e) => $e->blocks('edit', Block::relation('parts', 'products')))
            ->validate();
    }

    public function test_added_tabs_go_last_in_their_named_tabs_in_their_order(): void
    {
        $kabinet = (new Kabinet)->resource(Placing::class)
            ->extend(Placing::class, fn (Extension $e) => $e->tab('client', 'Orders', [Block::table('placing', id: 'o')], sort: 20))
            ->extend(Placing::class, fn (Extension $e) => $e->tab('client', 'Tasks', [Block::table('placing', id: 't')], sort: 10))
            ->validate();
        $pages = $kabinet->registeredResource('placing')->extendedPages();

        $this->assertSame([
            Block::form('placing'),
            Block::tabs([Block::tab('Phones', []), Block::tab('Tasks', [Block::table('placing', id: 't')]), Block::tab('Orders', [Block::table('placing', id: 'o')])]),
        ], $pages['edit']);
    }


    public function test_the_resource_places_added_tabs_by_hand_among_its_own(): void
    {
        $kabinet = (new Kabinet)->resource(PlacingTabs::class)
            ->extend(PlacingTabs::class, fn (Extension $e) => $e->tab('client', 'Orders', []))
            ->validate();

        $this->assertSame(
            [Block::tabs([Block::tab('Phones', []), Block::tab('Orders', []), Block::tab('Groups', [])])],
            $kabinet->registeredResource('placing-tabs')->extendedPages()['edit'],
        );
    }

    public function test_an_added_tab_named_like_another_fails_the_boot(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `placing` page `edit` tab `Phones` is there twice; `'.self::class.'` adds it by `Kabinet::extend`.');

        (new Kabinet)->resource(Placing::class)
            ->extend(Placing::class, fn (Extension $e) => $e->tab('client', 'Phones', []))
            ->validate();
    }

    public function test_a_tab_for_tabs_the_resource_lacks_fails_the_boot(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `products` has no tabs `client`; `'.self::class.'` adds a tab to them by `Kabinet::extend`.');

        (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->tab('client', 'Orders', []))
            ->validate();
    }

    /** @param list<Field> $fields */
    private static function keys(array $fields): array
    {
        return array_map(fn (Field $field) => $field->key, $fields);
    }
}

/** A resource that puts what modules add in a place of its own. */
final class Placing extends Resource
{
    public const MODEL = 'Placing';

    public const NAME = 'placing';

    public function form(): Form
    {
        return Form::make([TextInput::make('name'), ...$this->extensionFields(), TextInput::make('notes')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([...$this->extensionColumns(), TextColumn::make('name')]);
    }

    public function pages(): array
    {
        return [
            'index' => [Block::table(self::NAME)],
            'create' => [Block::form(self::NAME)],
            'edit' => [Block::form(self::NAME), Block::tabs([Block::tab('Phones', [])], name: 'client')],
        ];
    }
}

/** A resource that puts added tabs in the middle of its own. */
final class PlacingTabs extends Resource
{
    public const MODEL = 'PlacingTabs';

    public const NAME = 'placing-tabs';

    public function form(): Form
    {
        return Form::make([TextInput::make('name')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('name')]);
    }

    public function pages(): array
    {
        return [
            'index' => [Block::table(self::NAME)],
            'edit' => [Block::tabs([Block::tab('Phones', []), ...$this->extensionTabs('client'), Block::tab('Groups', [])])],
        ];
    }

    public function test_plugins_keys_go_under_extensions_and_two_with_one_key_clash(): void
    {
        $kabinet = (new Kabinet)->resource(Products::class)->extendSchema(fn () => ['history' => true]);
        $schema = (new Api($kabinet))->schema(new Request($this->user), 'products')->data;
        $this->assertSame(['history' => true], $schema['extensions']);
        $this->assertArrayNotHasKey('history', $schema);

        $kabinet->extendSchema(fn () => ['history' => false]);
        $this->expectExceptionMessage('Resource `products` schema: two plugins add `history`.');
        (new Api($kabinet))->schema(new Request($this->user), 'products');
    }
}
