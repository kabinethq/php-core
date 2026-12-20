<?php

namespace Kabinet\Tests;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;

/** A field's "?" (`hint`): its HTML is worked out each time the form is sent, not when it's defined. */
final class FieldHintTest extends TestCase
{
    public function test_the_hint_is_worked_out_when_the_form_is_sent(): void
    {
        $calls = 0;
        $form = Form::make([TextInput::make('status')->hint('Statuses', function () use (&$calls) {
            $calls++;

            return '<p>Open, closed.</p>';
        })]);
        $this->assertSame(0, $calls);

        $this->assertSame(['title' => 'Statuses', 'html' => '<p>Open, closed.</p>'], $form->schema('tasks')[0]['props']['hint']);
        $this->assertSame(1, $calls);
    }

    public function test_a_field_without_one_sends_none(): void
    {
        $this->assertArrayNotHasKey('hint', Form::make([TextInput::make('status')])->schema('tasks')[0]['props']);
    }
}
