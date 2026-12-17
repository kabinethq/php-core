<?php

namespace Kabinet\Tests\Form;

use InvalidArgumentException;
use Kabinet\Form\ColorInput;
use Kabinet\Form\Form;
use Kabinet\Form\KeyValueInput;
use Kabinet\Form\TextInput;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;

/** A textarea, a default by user and pairs of a key and its text. */
final class TextAndPairsTest extends TestCase
{
    public function test_a_multiline_text_input_says_its_rows(): void
    {
        $this->assertSame(4, TextInput::make('notes')->multiline()->schema('posts')['props']['rows']);
        $this->assertSame(2, TextInput::make('notes')->multiline(1)->schema('posts')['props']['rows']);
        $this->assertArrayNotHasKey('rows', TextInput::make('notes')->schema('posts')['props']);
    }

    public function test_a_default_by_user_shows_in_their_form_only(): void
    {
        $field = TextInput::make('emails')->default(fn (object $user) => "user{$user->id}@example.test");

        $this->assertSame('user7@example.test', Form::make([$field])->for($this->user)->schema('mailings')[0]['props']['default']);
        $this->assertArrayNotHasKey('default', $field->schema('mailings')['props']);
        $this->assertArrayNotHasKey('default', Form::make([TextInput::make('emails')->default(fn () => null)])->for($this->user)->schema('mailings')[0]['props']);
    }

    public function test_a_default_by_user_is_what_a_create_stores_when_they_cant_write_it(): void
    {
        $form = Form::make([TextInput::make('title'), TextInput::make('owner')->default(fn (object $user) => "#{$user->id}")->readonly(fn () => true)])->for($this->user);

        $this->assertSame(['owner' => '#7', 'title' => 'Hi'], $form->toCreate(['title' => 'Hi', 'owner' => 'someone'], null, $this->user));
    }

    public function test_a_default_by_user_is_a_single_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Form::make([TextInput::make('emails')->default(fn () => ['a'])])->for($this->user);
    }

    public function test_pairs_take_an_object_of_texts_under_keys_not_blank(): void
    {
        $form = Form::make([KeyValueInput::make('replacements')]);

        $this->assertSame(['replacements' => ['{name}' => 'Ann', '{n}' => '5', 'x' => '']], $form->toCreate(['replacements' => ['{name}' => 'Ann', '{n}' => 5, 'x' => null]], null, $this->user));
        $this->assertSame(['replacements' => []], $form->toCreate(['replacements' => []], null, $this->user));
        foreach (['text', ['' => 'a'], [' ' => 'a'], ['a' => ['b']], ['a' => true]] as $wrong) {
            $this->assertRejected(['replacements' => ['The Replacements field must be pairs of a key and a text.']], $form, ['replacements' => $wrong]);
        }
    }

    public function test_pairs_show_as_an_object_even_when_none(): void
    {
        $field = KeyValueInput::make('replacements')->labels('Find', 'Replace with');

        $this->assertEquals((object) [], $field->present(null));
        $this->assertSame('{}', json_encode($field->present([])));
        $this->assertSame('{"1":"one","a":"b"}', json_encode($field->present('{"1":"one","a":"b"}')));
        $this->assertSame(['label' => 'Replacements', 'key_label' => 'Find', 'value_label' => 'Replace with'], $field->schema('letters')['props']);
        $this->assertSame('KeyValueInput', $field->schema('letters')['component']);
    }

    public function test_a_colour_is_rrggbb_in_lower_case(): void
    {
        $form = Form::make([ColorInput::make('color')]);

        $this->assertSame(['color' => '#1a2b3c'], $form->toCreate(['color' => '#1a2b3c'], null, $this->user));
        foreach (['#1A2B3C', '1a2b3c', '#abc', 'red', 5] as $wrong) {
            $this->assertRejected(['color' => ['The Color field must be a colour such as #1a2b3c.']], $form, ['color' => $wrong]);
        }
        $this->assertSame('#aabbcc', ColorInput::make('color')->present('#AABBCC'));
    }

    private function assertRejected(array $errors, Form $form, array $data): void
    {
        try {
            $form->accept($data, $this->user);
            $this->fail('No validation error.');
        } catch (ValidationError $error) {
            $this->assertSame($errors, $error->errors());
        }
    }
}
