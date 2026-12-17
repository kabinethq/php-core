<?php

namespace Kabinet\Tests\Table;

use InvalidArgumentException;
use Kabinet\Table\DateFilter;
use PHPUnit\Framework\TestCase;

final class DateFilterTest extends TestCase
{
    public function test_a_day_is_itself_and_with_week_its_monday(): void
    {
        $this->assertSame('2026-12-09', DateFilter::make('day')->parse('2026-12-09', []));
        $this->assertArrayNotHasKey('week', DateFilter::make('day')->schema('tasks')['props'] ?? []);

        $week = DateFilter::make('week')->week();
        $this->assertTrue($week->schema('tasks')['props']['week']);
        foreach (['2026-12-07', '2026-12-09', '2026-12-13'] as $day) {
            $this->assertSame('2026-12-07', $week->parse($day, []));
        }
        $this->assertSame('2026-12-14', $week->parse('2026-12-14', []));
        $this->assertSame('2026-12-28', $week->parse('2027-01-01', []));
    }

    public function test_anything_but_a_day_is_refused(): void
    {
        foreach (['2026-12-9', '09.12.2026', '', null, ['2026-12-09']] as $bad) {
            try {
                DateFilter::make('day')->parse($bad, []);
                $this->fail('passed: '.json_encode($bad));
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Must be a date (YYYY-MM-DD).', $e->getMessage());
            }
        }
    }
}
