<?php

namespace Kabinet\Tests\Table;

use InvalidArgumentException;
use Kabinet\Table\RangeFilter;
use PHPUnit\Framework\TestCase;

final class RangeFilterTest extends TestCase
{
    public function test_whole_numbers_unless_decimal(): void
    {
        $this->assertSame(['min' => 10, 'max' => null], RangeFilter::make('price')->parse(['min' => '10'], []));
        $this->expectBad(RangeFilter::make('price'), '1.5');

        $decimal = RangeFilter::make('total')->decimal();
        $this->assertTrue($decimal->schema('orders')['props']['decimal']);
        $this->assertSame(['min' => '9.99', 'max' => '-1'], $decimal->parse(['min' => '9.99', 'max' => '-1'], []));
        foreach (['.5', '1e2', '007', '1.', 'cheap'] as $bad) {
            $this->expectBad($decimal, $bad);
        }
    }

    private function expectBad(RangeFilter $filter, string $bound): void
    {
        try {
            $filter->parse(['min' => $bound], []);
            $this->fail("`{$bound}` passed");
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Must be a number.', $e->getMessage());
        }
    }
}
