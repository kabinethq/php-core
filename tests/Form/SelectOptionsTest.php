<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\Form;
use Kabinet\Form\Select;
use Kabinet\Table\SelectFilter;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;

/** Options read per request (a closure), and a saved value kept though it is no longer an option (`keepCurrent`). */
final class SelectOptionsTest extends TestCase
{
    public function test_a_closure_is_read_when_the_options_are_needed_not_at_boot(): void
    {
        $reads = 0;
        $select = Select::make('gift')->options(function () use (&$reads) {
            $reads++;

            return ['1' => 'Book'];
        });
        $select->validate('Posts');
        $this->assertSame(0, $reads);

        $this->assertSame([['value' => '1', 'label' => 'Book']], $select->schema('posts')['props']['options']);
        $this->assertSame(['gift' => '1'], Form::make([$select])->accept(['gift' => '1'], $this->user));
        $this->assertSame(['gift' => ['The selected Gift is invalid.']], $this->errors(Form::make([$select]), ['gift' => '2'], (object) ['id' => 1, 'gift' => '3']));
    }

    public function test_a_filter_takes_a_closure_too(): void
    {
        $filter = SelectFilter::make('status')->options(fn () => ['draft' => 'Draft']);

        $this->assertSame([['value' => 'draft', 'label' => 'Draft']], $filter->schema('posts')['props']['options']);
        $this->assertSame('draft', $filter->parse('draft', []));
    }

    public function test_keep_current_lets_a_saved_record_keep_a_value_that_is_gone(): void
    {
        $form = Form::make([Select::make('gift')->options(['1' => 'Book'])->keepCurrent()]);
        $record = (object) ['id' => 1, 'gift' => 7];

        $this->assertSame([], $this->errors($form, ['gift' => '7'], $record));
        $this->assertSame(['gift' => ['The selected Gift is invalid.']], $this->errors($form, ['gift' => '8'], $record));
        $this->assertSame(['gift' => ['The selected Gift is invalid.']], $this->errors($form, ['gift' => '7'], (object) ['gift' => 7]));
    }

    private function errors(Form $form, array $input, object $record): array
    {
        try {
            $form->validate($input, $record, $this->user);

            return [];
        } catch (ValidationError $error) {
            return $error->errors();
        }
    }
}
