<?php

namespace Kabinet\Tests\Form;

use DateTimeImmutable;
use DateTimeZone;
use Kabinet\Backend;
use Kabinet\Form\DatePicker;
use Kabinet\Form\DateTimePicker;
use Kabinet\Form\Form;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;
use LogicException;

/** `minDate`, `maxDate` and `disabledWeekdays`: in the schema for the picker, and checked on save by the user's day. */
final class DateLimitsTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::timezone(null);
        parent::tearDown();
    }

    public function test_the_limits_go_to_the_schema_a_field_key_as_a_reference(): void
    {
        $props = DatePicker::make('call_on')->minDate('today')->maxDate('deadline')->disabledWeekdays([6, 0, 0])->schema('tasks')['props'];

        $this->assertSame('today', $props['min_date']);
        $this->assertSame(['field' => 'deadline'], $props['max_date']);
        $this->assertSame([0, 6], $props['disabled_weekdays']);
        $this->assertSame('2026-12-31', DatePicker::make('on')->maxDate('2026-12-31')->schema('tasks')['props']['max_date']);
    }

    public function test_a_day_outside_fixed_bounds_or_on_a_disabled_weekday_fails(): void
    {
        $form = Form::make([DatePicker::make('on')->minDate('2026-12-01')->maxDate('2026-12-31')->disabledWeekdays([0])]);

        $this->assertErrors(['on' => ['The On field must be a date after or equal to 2026-12-01.']], $form, ['on' => '2026-11-30']);
        $this->assertErrors(['on' => ['The On field must be a date before or equal to 2026-12-31.']], $form, ['on' => '2027-01-01']);
        $this->assertErrors(['on' => ['The On field must be on another day of the week.']], $form, ['on' => '2026-12-20']);
        $this->assertSame(['on' => '2026-12-21'], $form->accept(['on' => '2026-12-21'], $this->user));
        $this->assertSame(['on' => null], $form->accept(['on' => null], $this->user));
    }

    public function test_a_bound_by_another_field_reads_its_value_in_the_form(): void
    {
        $form = Form::make([DatePicker::make('deadline'), DatePicker::make('call_on')->maxDate('deadline')]);

        $this->assertErrors(['call_on' => ['The Call on field must be a date before or equal to 2026-12-24.']], $form, ['deadline' => '2026-12-24', 'call_on' => '2026-12-25']);
        $this->assertSame(['deadline' => '2026-12-24', 'call_on' => '2026-12-24'], $form->accept(['deadline' => '2026-12-24', 'call_on' => '2026-12-24'], $this->user));
        $this->assertSame(['deadline' => null, 'call_on' => '2027-06-01'], $form->accept(['deadline' => null, 'call_on' => '2027-06-01'], $this->user), 'No deadline, no bound.');
        // A record's save reads the stored deadline when only the date is sent.
        $this->expectValidationErrors(['call_on' => ['The Call on field must be a date before or equal to 2026-12-24.']],
            fn () => $form->validateValues(['call_on' => '2026-12-25'], ['deadline' => '2026-12-24', 'call_on' => null], $this->user));
    }

    public function test_moving_the_bound_alone_rechecks_the_stored_date_it_limits(): void
    {
        $form = Form::make([DatePicker::make('deadline'), DatePicker::make('call_on')->maxDate('deadline')]);

        $this->expectValidationErrors(['call_on' => ['The Call on field must be a date before or equal to 2026-12-20.']],
            fn () => $form->validateValues(['deadline' => '2026-12-20'], ['deadline' => '2026-12-24', 'call_on' => '2026-12-22'], $this->user));
    }

    public function test_a_moment_bound_is_its_day_in_the_panel_s_zone(): void
    {
        Backend::timezone('Europe/Kyiv');
        $form = Form::make([DateTimePicker::make('deadline'), DatePicker::make('call_on')->maxDate('deadline')]);

        // 23:30 UTC on the 23rd is already the 24th in Kyiv.
        $this->assertSame(['deadline' => '2026-12-23T23:30:00Z', 'call_on' => '2026-12-24'],
            $form->accept(['deadline' => '2026-12-23T23:30:00Z', 'call_on' => '2026-12-24'], $this->user));
    }

    public function test_a_moment_is_checked_by_its_day_in_the_field_s_zone(): void
    {
        $form = Form::make([DateTimePicker::make('at')->timezone('Europe/Kyiv')->disabledWeekdays([0])]);

        // Saturday 23:30 UTC is Sunday in Kyiv.
        $this->assertErrors(['at' => ['The At field must be on another day of the week.']], $form, ['at' => '2026-12-19T23:30:00Z']);
        $this->assertSame(['at' => '2026-12-19T20:00:00Z'], $form->accept(['at' => '2026-12-19T20:00:00Z'], $this->user));
    }

    public function test_today_is_the_panel_s_day(): void
    {
        Backend::timezone('UTC');
        $today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $form = Form::make([DatePicker::make('on')->minDate('today')]);

        $this->assertErrors(['on' => ['The On field must be a date after or equal to '.$today->format('Y-m-d').'.']], $form, ['on' => $today->modify('-1 day')->format('Y-m-d')]);
        $this->assertSame(['on' => $today->format('Y-m-d')], $form->accept(['on' => $today->format('Y-m-d')], $this->user));
    }

    public function test_without_a_zone_today_is_any_user_s_today(): void
    {
        $today = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $form = Form::make([DatePicker::make('on')->minDate('today')->maxDate('today')]);

        // Some user's today is UTC's; none's is two days off it.
        $this->assertSame(['on' => $today->format('Y-m-d')], $form->accept(['on' => $today->format('Y-m-d')], $this->user));
        $this->expectException(ValidationError::class);
        $form->accept(['on' => $today->modify('-2 days')->format('Y-m-d')], $this->user);
    }

    public function test_a_bound_names_a_field_of_the_form(): void
    {
        $this->expectExceptionObject(new LogicException('Form field `call_on`: no field `deadline` to bound its dates.'));
        Form::make([DatePicker::make('call_on')->maxDate('deadline')])->validateDependencies('Form');
    }

    private function assertErrors(array $errors, Form $form, array $values): void
    {
        $this->expectValidationErrors($errors, fn () => $form->accept($values, $this->user));
    }

    private function expectValidationErrors(array $errors, \Closure $check): void
    {
        try {
            $check();
            $this->fail('No validation error.');
        } catch (ValidationError $error) {
            $this->assertSame($errors, $error->errors());
        }
    }
}
