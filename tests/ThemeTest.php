<?php

namespace Kabinet\Tests;

use Kabinet\Backend;

final class ThemeTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::theme('system');
        parent::tearDown();
    }

    public function test_without_a_theme_name_or_picker_both_are_absent(): void
    {
        Backend::theme('light', true);
        $this->assertSame(['default' => 'light', 'switcher' => true], Backend::themeSettings());
    }

    public function test_a_theme_name_alone(): void
    {
        Backend::theme('system', name: 'slate');
        $this->assertSame(['default' => 'system', 'name' => 'slate'], Backend::themeSettings());
    }

    public function test_a_theme_name_with_a_picker(): void
    {
        Backend::theme('dark', true, 'slate', true);
        $this->assertSame(['default' => 'dark', 'switcher' => true, 'name' => 'slate', 'picker' => true], Backend::themeSettings());
    }

    public function test_an_empty_theme_name_is_refused(): void
    {
        $this->expectException(\LogicException::class);
        Backend::theme('system', name: '');
    }
}
