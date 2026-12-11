<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use Kabinet\Backend;

final class ButtonsTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::buttons(null);
        Backend::headings('plain');
        parent::tearDown();
    }

    public function test_an_action_says_its_icon_and_how_its_button_shows(): void
    {
        $schema = Action::record('send', fn () => null)->icon('send')->button('icon')->schema('suppliers', new \stdClass);
        $this->assertSame('send', $schema['icon']);
        $this->assertSame('icon', $schema['display']['show']);
    }

    public function test_an_action_without_them_leaves_both_out(): void
    {
        $schema = Action::record('send', fn () => null)->schema('suppliers', new \stdClass);
        $this->assertArrayNotHasKey('icon', $schema);
        $this->assertArrayNotHasKey('display', $schema);
    }

    public function test_the_panel_buttons_setting(): void
    {
        $this->assertNull(Backend::buttonsSetting());
        Backend::buttons('label');
        $this->assertSame('label', Backend::buttonsSetting());
    }

    public function test_an_action_in_the_menu(): void
    {
        $this->assertSame(['menu' => true], Action::standalone('export', fn () => null)->inMenu()->schema('suppliers', new \stdClass)['display']);
    }

    public function test_the_panel_headings_setting_and_a_table_s_own_heading(): void
    {
        $this->assertSame('plain', Backend::headingsSetting());
        Backend::headings('bar');
        $this->assertSame('bar', Backend::headingsSetting());
        $this->assertFalse(\Kabinet\Block::table('products', heading: false)['heading']);
        $this->assertSame('Logins', \Kabinet\Block::relation('logins', 'logins', heading: 'Logins')['heading']);
        $this->assertArrayNotHasKey('heading', \Kabinet\Block::table('products'));
        $this->assertSame(50, \Kabinet\Block::table('products', perPage: 50)['per_page']);
        $this->expectException(\LogicException::class);
        Backend::headings('strip');
    }

    public function test_an_unknown_show_is_refused(): void
    {
        $this->expectException(\LogicException::class);
        Action::record('send', fn () => null)->button('text');
    }

    public function test_a_record_action_says_where_it_shows(): void
    {
        $this->assertArrayNotHasKey('display', Action::record('send', fn () => null)->schema('suppliers', new \stdClass));
        $this->assertSame(['view', 'edit'], Action::record('send', fn () => null)->showOn('view', 'edit', 'view')->schema('suppliers', new \stdClass)['display']['on']);

        $this->expectException(\InvalidArgumentException::class);
        Action::record('send', fn () => null)->showOn('index');
    }
}
