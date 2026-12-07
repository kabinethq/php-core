<?php

namespace Kabinet\Tests;

use Kabinet\Panel;

final class DiscoverTest extends TestCase
{
    public function test_it_registers_the_resources_and_pages_under_a_directory_and_skips_the_rest(): void
    {
        $panel = (new Panel)->discover(__DIR__.'/Fixtures/Discovered', 'Kabinet\\Tests\\Fixtures\\Discovered');

        $this->assertNotNull($panel->registeredResource('invoices'));
        $this->assertNotNull($panel->registeredPage('board'));
        $this->assertSame([['label' => 'Board', 'page' => 'board'], ['label' => 'Invoices', 'resource' => 'invoices']], $panel->menuFor($this->user));
    }

    public function test_a_missing_directory_registers_nothing(): void
    {
        $this->assertSame([], (new Panel)->discover(__DIR__.'/Nowhere', 'App\\Kabinet')->menuFor($this->user));
    }
}
