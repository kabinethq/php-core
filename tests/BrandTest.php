<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use PHPUnit\Framework\TestCase;

final class BrandTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::brand(null);
    }

    public function test_the_brand_keeps_only_what_is_set(): void
    {
        $this->assertSame([], Backend::brandSetting());
        Backend::brand('DtKt', '/logo.svg');
        $this->assertSame(['name' => 'DtKt', 'logo' => '/logo.svg'], Backend::brandSetting());
        Backend::brand(null, '/logo.svg');
        $this->assertSame(['logo' => '/logo.svg'], Backend::brandSetting());
        Backend::brand('');
        $this->assertSame([], Backend::brandSetting());
    }
}
