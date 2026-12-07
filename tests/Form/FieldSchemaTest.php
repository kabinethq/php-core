<?php

namespace Kabinet\Tests\Form;

use InvalidArgumentException;
use Kabinet\Form\Field;
use Kabinet\Form\Select;
use Kabinet\Form\TextInput;
use LogicException;
use PHPUnit\Framework\TestCase;

/** A field's schema holds to the protocol's: what it can't carry fails where it's declared or built. */
final class FieldSchemaTest extends TestCase
{
    public function test_no_dependencies_is_no_depends_on(): void
    {
        $this->assertArrayNotHasKey('depends_on', Select::make('city')->dependsOn(['country'])->dependsOn([])->schema('customers')['props']);
    }

    public function test_a_default_is_a_single_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TextInput::make('tags')->default(['a', 'b']);
    }

    public function test_a_field_of_no_built_in_component_fails_its_schema(): void
    {
        $rating = new class('rating') extends Field
        {
            protected function accepts(mixed $value, ?object $record): bool
            {
                return true;
            }
        };

        $this->assertSame('acme/Rating', (clone $rating)->component('acme/Rating')->schema('products')['component']);
        $this->expectException(LogicException::class);
        $rating->schema('products');
    }
}
