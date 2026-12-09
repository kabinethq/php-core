<?php

namespace Kabinet\Tests;

use Kabinet\Menu;
use Kabinet\Kabinet;
use Kabinet\Tests\Fixtures\Attachments;
use Kabinet\Tests\Fixtures\Customers;
use Kabinet\Tests\Fixtures\Dashboard;
use Kabinet\Tests\Fixtures\Invoices;
use Kabinet\Tests\Fixtures\Orders;
use Kabinet\Tests\Fixtures\Reports;
use Kabinet\Tests\Fixtures\Secrets;
use LogicException;

require_once __DIR__.'/Fixtures/MenuFixtures.php';

final class MenuTest extends TestCase
{
    private object $admin;

    private object $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = (object) ['id' => 1, 'admin' => true];
        $this->clerk = (object) ['id' => 2, 'admin' => false];
    }

    private function kabinet(): Kabinet
    {
        return (new Kabinet)->resource(Orders::class)->resource(Customers::class)->resource(Secrets::class)
            ->page(Dashboard::class)->page(Reports::class);
    }

    public function test_without_a_menu_of_its_own_the_panel_lists_pages_then_resources_in_their_groups(): void
    {
        $this->assertSame([
            // Sales holds Customers (-5), so it sorts before Dashboard (0).
            ['label' => 'Sales', 'items' => [
                // Customers sorts at -5; Reports and Orders keep their order.
                ['label' => 'Customers', 'resource' => 'customers'],
                ['label' => 'Reports', 'page' => 'reports'],
                ['label' => 'Orders', 'icon' => 'shopping-cart', 'resource' => 'orders'],
            ]],
            ['label' => 'Dashboard', 'page' => 'dashboard'],
            ['label' => 'Secrets', 'resource' => 'secrets'],
        ], $this->kabinet()->menuFor($this->admin));
    }

    public function test_a_group_with_a_sort_of_its_own_keeps_it(): void
    {
        $kabinet = $this->kabinet()->extendMenu(fn (Menu $menu) => $menu->in('Sales')->sort(5));

        $this->assertSame(['Dashboard', 'Secrets', 'Sales'], array_column($kabinet->menuFor($this->admin), 'label'));
    }

    public function test_entries_the_user_may_not_open_are_left_out(): void
    {
        $this->assertSame([
            ['label' => 'Sales', 'items' => [
                ['label' => 'Customers', 'resource' => 'customers'],
                ['label' => 'Orders', 'icon' => 'shopping-cart', 'resource' => 'orders'],
            ]],
            ['label' => 'Dashboard', 'page' => 'dashboard'],
        ], $this->kabinet()->menuFor($this->clerk));
    }

    public function test_the_app_may_build_the_whole_menu(): void
    {
        $kabinet = $this->kabinet()->menu(fn (Menu $menu) => $menu->add(
            Menu::group('Shop', [Menu::resource(Orders::class)->label('All orders')->sort(2), Menu::resource(Secrets::class)->sort(1)])->icon('store'),
            Menu::page(Dashboard::class)->sort(10),
        ));

        $this->assertSame([
            ['label' => 'Shop', 'icon' => 'store', 'items' => [
                ['label' => 'Secrets', 'resource' => 'secrets'],
                ['label' => 'All orders', 'icon' => 'shopping-cart', 'resource' => 'orders'],
            ]],
            ['label' => 'Dashboard', 'page' => 'dashboard'],
        ], $kabinet->menuFor($this->admin));
    }

    public function test_a_group_left_empty_for_the_user_is_left_out(): void
    {
        $kabinet = $this->kabinet()->menu(fn (Menu $menu) => $menu->add(
            Menu::group('Admin', [Menu::resource(Secrets::class), Menu::page(Reports::class)]),
            Menu::page(Dashboard::class),
        ));

        $this->assertSame([['label' => 'Dashboard', 'page' => 'dashboard']], $kabinet->menuFor($this->clerk));
    }

    public function test_can_hides_an_entry_and_only_true_shows_it(): void
    {
        $kabinet = $this->kabinet()->menu(fn (Menu $menu) => $menu->add(
            Menu::resource(Orders::class)->can(fn (object $user) => $user->admin),
            Menu::group('Truthy', [Menu::page(Dashboard::class)])->can(fn () => 1),
        ));

        $this->assertSame([], $kabinet->menuFor($this->clerk));
        $this->assertSame(['Orders'], array_column($kabinet->menuFor($this->admin), 'label'));
    }

    public function test_modules_add_to_existing_groups_and_make_new_ones(): void
    {
        $kabinet = $this->kabinet()
            ->extendMenu(fn (Menu $menu) => $menu->in('Sales')->add(Menu::page(Dashboard::class)->label('Sales board')->sort(-10)))
            ->extendMenu(fn (Menu $menu) => $menu->in('Tools', 'Hidden')->icon('wrench')->add(Menu::resource(Secrets::class)));

        $sales = $kabinet->menuFor($this->admin)[0];
        $this->assertSame('Sales', $sales['label']);
        $this->assertSame('Sales board', $sales['items'][0]['label']);
        $this->assertSame(
            ['label' => 'Tools', 'items' => [['label' => 'Hidden', 'icon' => 'wrench', 'items' => [['label' => 'Secrets', 'resource' => 'secrets']]]]],
            array_values(array_filter($kabinet->menuFor($this->admin), fn (array $entry) => $entry['label'] === 'Tools'))[0],
        );
    }

    public function test_extensions_also_extend_the_apps_own_menu_and_get_the_user(): void
    {
        $kabinet = $this->kabinet()
            ->menu(fn (Menu $menu) => $menu->add(Menu::page(Dashboard::class)))
            ->extendMenu(fn (Menu $menu, object $user) => $user->admin ? $menu->add(Menu::resource(Secrets::class)) : null);

        $this->assertSame(['Dashboard', 'Secrets'], array_column($kabinet->menuFor($this->admin), 'label'));
        $this->assertSame(['Dashboard'], array_column($kabinet->menuFor($this->clerk), 'label'));
    }

    public function test_a_link_to_an_unregistered_resource_is_the_developers_bug(): void
    {
        $kabinet = (new Kabinet)->menu(fn (Menu $menu) => $menu->add(Menu::resource(Orders::class)));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('the resource `orders` is not registered');
        $kabinet->menuFor($this->admin);
    }

    public function test_a_link_takes_no_entries(): void
    {
        $this->expectException(LogicException::class);
        Menu::page(Dashboard::class)->add(Menu::resource(Orders::class));
    }

    public function test_a_group_is_found_by_its_key_whatever_its_label(): void
    {
        $kabinet = $this->kabinet()
            ->menu(fn (Menu $menu) => $menu->add(
                Menu::group('Магазин', [Menu::resource(Orders::class)], key: 'shop'),
                Menu::group('Статистика', [Menu::page(Dashboard::class)], key: 'shop-stats'),
            ))
            // Another module's links, in both groups; a group made by `in` is labeled later by whoever knows it.
            ->extendMenu(fn (Menu $menu) => $menu->in('shop')->add(Menu::resource(Customers::class)->label('Передплата')))
            ->extendMenu(fn (Menu $menu) => $menu->in('shop-stats')->add(Menu::resource(Secrets::class)->label('Передплата')))
            ->extendMenu(fn (Menu $menu) => $menu->in('bank')->add(Menu::link('Банк', '/legacy/bank')))
            ->extendMenu(fn (Menu $menu) => $menu->in('bank')->label('Банк')->icon('landmark'));

        $this->assertSame([
            ['label' => 'Магазин', 'items' => [['label' => 'Передплата', 'resource' => 'customers'], ['label' => 'Orders', 'icon' => 'shopping-cart', 'resource' => 'orders']]],
            ['label' => 'Статистика', 'items' => [['label' => 'Dashboard', 'page' => 'dashboard'], ['label' => 'Передплата', 'resource' => 'secrets']]],
            ['label' => 'Банк', 'icon' => 'landmark', 'items' => [['label' => 'Банк', 'url' => '/legacy/bank']]],
        ], $kabinet->menuFor($this->admin));
    }

    public function test_a_link_goes_only_to_a_path_or_a_web_url(): void
    {
        Menu::link('Docs', 'https://kabinethq.com');
        Menu::link('Legacy', '/legacy/bank');
        foreach (['javascript:alert(1)', '//evil.test', 'evil.test', 'data:text/html,x'] as $url) {
            try {
                Menu::link('Bad', $url);
                $this->fail("`{$url}` was accepted.");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_resource_link_opens_a_filtered_list_a_record_or_the_create_form(): void
    {
        $kabinet = $this->kabinet()->menu(fn (Menu $menu) => $menu->add(
            Menu::resource(Orders::class)->label('Paid')->filters(['status' => 'paid', 'total' => ['min' => '5']]),
            Menu::resource(Orders::class)->label('Order 7')->record(7),
            Menu::resource(Orders::class)->label('New order')->create(),
        ));

        $this->assertSame([
            ['label' => 'Paid', 'icon' => 'shopping-cart', 'resource' => 'orders', 'filters' => ['status' => 'paid', 'total' => ['min' => '5']]],
            ['label' => 'Order 7', 'icon' => 'shopping-cart', 'resource' => 'orders', 'record' => '7'],
            ['label' => 'New order', 'icon' => 'shopping-cart', 'resource' => 'orders', 'create' => true],
        ], $kabinet->menuFor($this->admin));
    }

    public function test_only_one_place_in_a_resource_and_only_on_a_resource_link(): void
    {
        foreach ([fn () => Menu::resource(Orders::class)->record(1)->create(), fn () => Menu::page(Dashboard::class)->create()] as $wrong) {
            try {
                $wrong();
                $this->fail('Accepted.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_label_and_group_may_come_from_methods_instead_of_constants(): void
    {
        $kabinet = (new Kabinet)->resource(Invoices::class);

        $this->assertSame([['label' => 'Продажі', 'items' => [['label' => 'Рахунки', 'resource' => 'invoices']]]], $kabinet->menuFor($this->admin));
    }

    public function test_a_resource_without_a_menu_entry_stays_registered(): void
    {
        $kabinet = $this->kabinet()->resource(Attachments::class);

        $this->assertNotContains('Attachments', array_column($kabinet->menuFor($this->admin), 'label'));
        $this->assertSame('attachments', $kabinet->get('attachments', $this->admin)::NAME);
    }

    public function test_a_group_takes_the_panel_s_icon_and_sort_unless_it_has_its_own(): void
    {
        $kabinet = $this->kabinet()->group('Sales', icon: 'store', sort: 5)->group('Nowhere', icon: 'x');
        $menu = $kabinet->menuFor($this->admin);

        $this->assertSame(['Dashboard', 'Secrets', 'Sales'], array_column($menu, 'label'));
        $this->assertSame('store', $menu[2]['icon']);
        $own = $kabinet->extendMenu(fn (Menu $menu) => $menu->in('Sales')->icon('coins')->sort(-1))->menuFor($this->admin);
        $this->assertSame(['Sales', 'coins'], [$own[0]['label'], $own[0]['icon']]);
    }
}
