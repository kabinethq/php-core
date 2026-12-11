<?php

namespace Kabinet\Tests;

use Kabinet\Form\Select;
use Kabinet\Infolist\BadgeEntry;
use Kabinet\Table\BadgeColumn;
use PHPUnit\Framework\TestCase;

/** An int column's value matches its options, which the schema sends as strings. */
final class OptionValuesTest extends TestCase
{
    public function test_a_number_is_sent_as_its_option_value(): void
    {
        $options = [0 => 'Off', 1 => 'On', 10 => 'Gone'];

        $this->assertSame('1', Select::make('active')->options($options)->present(1));
        $this->assertSame('0', BadgeColumn::make('active')->options($options)->present(0));
        $this->assertSame('10', BadgeEntry::make('active')->options($options)->present(10));
    }

    public function test_a_string_and_null_stay_as_they_are(): void
    {
        $this->assertSame('draft', Select::make('status')->options(['draft' => 'Draft'])->present('draft'));
        $this->assertNull(BadgeColumn::make('status')->options(['draft' => 'Draft'])->present(null));
    }

    public function test_a_serializable_value_is_sent_as_what_it_serializes_to(): void
    {
        $type = new class implements \JsonSerializable
        {
            public function jsonSerialize(): int
            {
                return 2;
            }
        };

        $this->assertSame('2', BadgeColumn::make('type')->options([2 => 'Person'])->present($type));
    }
}
