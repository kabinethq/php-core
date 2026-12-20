<?php

namespace Kabinet\Tests\Table;

use Kabinet\Table\TextFilter;
use PHPUnit\Framework\TestCase;

final class FilterComponentTest extends TestCase
{
    public function test_a_filter_may_name_a_plugins_component(): void
    {
        $this->assertSame('TextFilter', TextFilter::make('q')->schema('posts')['component']);

        $schema = TextFilter::make('q')->label('Query')->component('acme/Query', ['fields' => ['title']])->schema('posts');
        $this->assertSame('acme/Query', $schema['component']);
        $this->assertSame(['title'], $schema['props']['fields']);
        $this->assertSame('Query', $schema['props']['label']);
    }
}
