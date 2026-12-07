<?php

namespace Kabinet\Tests;

use Kabinet\Options;
use Kabinet\Tests\Fixtures\Priority;
use Kabinet\Tests\Fixtures\Status;
use PHPUnit\Framework\TestCase;

final class OptionsTest extends TestCase
{
    private const CITIES = [
        ['value' => 'kyiv', 'label' => 'Kyiv', 'depends' => ['country' => ['ua']]],
        ['value' => 'lviv', 'label' => 'Lviv', 'depends' => ['country' => ['ua'], 'region' => ['west']]],
        ['value' => 'other', 'label' => 'Other'],
    ];

    public function test_a_value_label_array_becomes_options_with_text_values(): void
    {
        $this->assertSame(
            [['value' => '1', 'label' => 'One'], ['value' => 'two', 'label' => 'Two']],
            Options::schema([1 => 'One', 'two' => 'Two']),
        );
    }

    public function test_an_enum_gives_each_case_its_value_and_label(): void
    {
        $this->assertSame(
            [['value' => 'draft', 'label' => 'Draft'], ['value' => 'published', 'label' => 'Published']],
            Options::schema(Status::class),
        );
    }

    public function test_an_int_backed_enum_gives_text_values(): void
    {
        $this->assertSame([['value' => '1', 'label' => 'Low'], ['value' => '2', 'label' => 'High']], Options::schema(Priority::class));
    }

    public function test_a_list_of_options_keeps_depends_and_casts_values_to_text(): void
    {
        $this->assertSame(
            [['value' => '5', 'label' => 'Five', 'depends' => ['size' => ['l']]]],
            Options::schema([['value' => 5, 'label' => 'Five', 'depends' => ['size' => ['l']]]]),
        );
    }

    public function test_values_are_what_the_client_sends_back(): void
    {
        $this->assertSame(['draft', 'published'], Options::values(Status::class));
        $this->assertSame(['1', '2'], Options::values([1 => 'One', 2 => 'Two']));
    }

    public function test_an_option_applies_when_every_parent_value_is_listed(): void
    {
        $this->assertSame(['kyiv', 'lviv', 'other'], Options::matching(self::CITIES, ['country' => 'ua', 'region' => 'west']));
        $this->assertSame(['kyiv', 'other'], Options::matching(self::CITIES, ['country' => 'ua']));
    }

    public function test_a_blank_parent_allows_only_options_without_depends(): void
    {
        $this->assertSame(['other'], Options::matching(self::CITIES, []));
    }

    public function test_parents_are_every_key_the_options_depend_on_once(): void
    {
        $this->assertSame(['country', 'region'], Options::parents(self::CITIES));
        $this->assertSame([], Options::parents(Status::class));
    }
}
