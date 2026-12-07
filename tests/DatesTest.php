<?php

namespace Kabinet\Tests;

use DateTimeImmutable;
use InvalidArgumentException;
use Kabinet\Backend;
use Kabinet\Dates;
use Kabinet\Form\DatePicker;
use Kabinet\Form\DateTimePicker;
use Kabinet\Infolist\DateEntry;
use Kabinet\Table\DateColumn;
use Kabinet\Table\DateRangeFilter;
use PHPUnit\Framework\TestCase;

/** Days and moments between the protocol (UTC) and the database (the app's zone), in an app east of UTC. */
final class DatesTest extends TestCase
{
    private string $zone;

    protected function setUp(): void
    {
        $this->zone = date_default_timezone_get();
        date_default_timezone_set('Europe/Kyiv');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->zone);
    }

    public function test_a_day_is_the_app_s_day_however_the_orm_wrote_it(): void
    {
        // Eloquent serializes a `date` cast's midnight in UTC: the evening before, in Kyiv.
        $this->assertSame('2026-12-07', Dates::day('2026-12-06T22:00:00.000000Z'));
        $this->assertSame('2026-12-07', Dates::day('2026-12-07'));
        $this->assertSame('2026-12-07', Dates::day(new DateTimeImmutable('2026-12-07')));
        $this->assertNull(Dates::day(null));
    }

    public function test_a_moment_is_utc_however_the_orm_wrote_it(): void
    {
        $this->assertSame('2026-12-07T08:15:30Z', Dates::moment('2026-12-07 10:15:30'));
        $this->assertSame('2026-12-07T08:15:30Z', Dates::moment('2026-12-07T08:15:30.123456Z'));
        $this->assertSame('not a date', Dates::moment('not a date'));
    }

    public function test_a_moment_is_stored_as_the_app_s_wall_time(): void
    {
        $this->assertSame('2026-12-07 10:15:30', DateTimePicker::make('at')->store('2026-12-07T08:15:30Z'));
    }

    public function test_the_protocol_s_formats_only(): void
    {
        $day = DatePicker::make('day');
        $this->assertNull($day->typeError('2026-02-28', null, false));
        $this->assertSame('The Day field must be a date (YYYY-MM-DD).', $day->typeError('2026-02-30', null, false));
        $this->assertNotNull($day->typeError('07.12.2026', null, false));

        $at = DateTimePicker::make('at');
        $this->assertNull($at->typeError('2026-12-07T08:15:30.5Z', null, false));
        $this->assertNotNull($at->typeError('2026-12-07T08:15:30+02:00', null, false));
        $this->assertNotNull($at->typeError('2026-12-07T24:00:00Z', null, false));
    }

    public function test_a_cell_is_read_in_the_app_s_zone(): void
    {
        $this->assertSame('2026-12-07', DatePicker::make('day')->fromCell('07.12.2026'));
        $this->assertSame('2026-12-07T08:15:00Z', DateTimePicker::make('at')->fromCell('2026-12-07 10:15'));
        $this->assertSame('soon', DatePicker::make('day')->fromCell(' soon '));
    }

    public function test_columns_and_entries_present_days_or_moments(): void
    {
        $this->assertSame('2026-12-07', DateColumn::make('day')->present('2026-12-06T22:00:00.000000Z'));
        $this->assertSame('2026-12-07T08:15:30Z', DateColumn::make('at')->time()->present('2026-12-07 10:15:30'));
        $this->assertSame(['label' => 'At', 'time' => true], DateEntry::make('at')->time()->schema()['props']);
    }

    public function test_a_range_of_days_or_of_moments(): void
    {
        $days = DateRangeFilter::make('day');
        $this->assertSame(['from' => '2026-12-01', 'before' => null], $days->parse(['from' => '2026-12-01', 'before' => ''], []));
        $this->assertArrayNotHasKey('time', $days->schema('posts')['props']);

        $moments = DateRangeFilter::make('at')->time();
        $this->assertSame(['from' => null, 'before' => '2026-12-08 00:00:00'], $moments->parse(['before' => '2026-12-07T22:00:00Z'], []));
        $this->assertTrue($moments->schema('posts')['props']['time']);
    }

    public function test_a_range_takes_its_own_format_and_ends(): void
    {
        foreach ([['from' => '2026-12-07T00:00:00Z'], ['to' => '2026-12-07'], ['2026-12-07'], '2026-12-07'] as $bad) {
            try {
                DateRangeFilter::make('day')->parse($bad, []);
                $this->fail('Took '.json_encode($bad));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_time_zone_is_an_iana_name_and_implies_a_moment(): void
    {
        $this->assertSame('Europe/Kyiv', DateTimePicker::make('at')->timezone('Europe/Kyiv')->schema('posts')['props']['timezone']);
        $this->assertSame(['label' => 'At', 'time' => true, 'timezone' => 'UTC'], DateEntry::make('at')->timezone('UTC')->schema()['props']);
        $props = DateRangeFilter::make('at')->timezone('America/New_York')->schema('posts')['props'];
        $this->assertSame([true, 'America/New_York'], [$props['time'], $props['timezone']]);

        // An old alias is still a zone: `listIdentifiers` lists only the current names.
        $this->assertSame('Europe/Kiev', DateColumn::make('at')->timezone('Europe/Kiev')->schema()['props']['timezone']);
        foreach (['+02:00', 'EET'] as $name) {
            try {
                DateColumn::make('at')->timezone($name);
                $this->fail("{$name} is no zone's name");
            } catch (\LogicException) {
            }
        }

        $this->expectExceptionMessage('Time zone `Kyiv`: expected an IANA name, such as `Europe/Kyiv` or `UTC`.');
        DateColumn::make('at')->timezone('Kyiv');
    }

    public function test_the_panel_s_time_zone(): void
    {
        Backend::timezone('Europe/Kyiv');
        $this->assertSame('Europe/Kyiv', Backend::timezoneSetting());
        Backend::timezone(null);
        $this->assertNull(Backend::timezoneSetting());
    }
}
