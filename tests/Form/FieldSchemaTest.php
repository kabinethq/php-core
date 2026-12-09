<?php

namespace Kabinet\Tests\Form;

use InvalidArgumentException;
use Kabinet\Form\Field;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\RichEditor;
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

    public function test_full_width_is_a_flag_only_when_set(): void
    {
        $this->assertTrue(RichEditor::make('body')->fullWidth()->schema('posts')['props']['full_width']);
        $this->assertArrayNotHasKey('full_width', RichEditor::make('body')->schema('posts')['props']);
    }

    public function test_helper_text_is_a_prop_only_when_set(): void
    {
        $this->assertSame('CSV, UTF-8', TextInput::make('file')->helperText('CSV, UTF-8')->schema('imports')['props']['helper_text']);
        $this->assertArrayNotHasKey('helper_text', TextInput::make('file')->schema('imports')['props']);
    }

    public function test_depends_on_a_mapped_column_still_names_the_form_key(): void
    {
        $field = RelationshipSelect::make('to_item_id')->relationship('toItem', 'code')->dependsOn(['scope', 'to_type_id' => 'type_id']);

        $this->assertSame(['scope', 'to_type_id'], $field->schema('mappings')['props']['depends_on']);
        $this->assertSame(['scope' => 'a', 'type_id' => '3'], $field->byColumn(['scope' => 'a', 'to_type_id' => '3']));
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
