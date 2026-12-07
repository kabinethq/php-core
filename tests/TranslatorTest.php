<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\English;
use Kabinet\Form\TextInput;
use Kabinet\Ports\Translator;
use Kabinet\Validation\Rule;
use Kabinet\Validation\Validator;

/** The core's text is English and its own key: a translator gets the text and the params, and the core's catalogs are valid. */
final class TranslatorTest extends TestCase
{
    protected function tearDown(): void
    {
        Backend::translateWith(new English);
        parent::tearDown();
    }

    public function test_english_fills_the_params_longest_name_first(): void
    {
        $this->assertSame('5 of 50', English::fill(':max of :maximum', ['max' => 5, 'maximum' => 50]));
    }

    public function test_validation_messages_go_through_the_translator_with_their_params(): void
    {
        Backend::translateWith(new class implements Translator
        {
            public function locale(): string
            {
                return 'uk';
            }

            public function translate(string $text, array $params = []): string
            {
                return '['.$text.'] '.json_encode($params);
            }
        });

        $errors = Validator::errors(['title' => str_repeat('x', 5)], ['title' => [Rule::string(), Rule::maxLength(3)]], ['title' => 'Title']);
        $this->assertSame(['title' => ['[The :attribute field must not be greater than :max characters.] {"attribute":"Title","max":3}']], $errors);
        $this->assertSame('[The :attribute field must be text.] {"attribute":"Title"}', TextInput::make('title')->label('Title')->typeError(5, null, false));
    }

    public function test_every_catalog_is_a_flat_object_of_text(): void
    {
        foreach (glob(English::TRANSLATIONS.'/*.json') as $file) {
            $messages = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $this->assertIsArray($messages, $file);
            $this->assertSame($messages, array_filter($messages, is_string(...)), $file);
        }
    }
}
