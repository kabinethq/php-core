<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use Kabinet\Form\CheckboxList;
use Kabinet\Form\FileInput;
use Kabinet\Form\KeyValueInput;
use Kabinet\Form\RelationshipSelect;
use LogicException;
use Kabinet\Validation\ValidationError;

/** Which policy ability an action checks on each record, and which fields its form may hold. */
final class ActionAbilityTest extends TestCase
{
    public function test_a_record_action_checks_update_and_a_destructive_one_delete(): void
    {
        $handler = fn () => null;

        $this->assertSame('update', Action::record('publish', $handler)->getAbility());
        $this->assertSame('delete', Action::record('discard', $handler)->destructive()->getAbility());
        $this->assertSame('delete', Action::bulk('discard', $handler)->destructive()->getAbility());
        $this->assertSame('viewAny', Action::standalone('purge', $handler)->destructive()->getAbility());
    }

    public function test_an_ability_given_wins_whatever_the_order(): void
    {
        $handler = fn () => null;

        $this->assertSame('archive', Action::record('a', $handler)->ability('archive')->destructive()->getAbility());
        $this->assertSame('archive', Action::record('a', $handler)->destructive()->ability('archive')->getAbility());
    }

    public function test_a_relationship_of_the_model_belongs_on_a_record_action_only(): void
    {
        $field = fn () => RelationshipSelect::make('supplier_id')->relationship('supplier', 'name');
        Action::record('a', fn () => null)->field($field())->validate('Resource `x`');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `x` action `a` field `supplier_id`: a relationship of the model needs the record of a record action');
        Action::bulk('a', fn () => null)->field($field())->validate('Resource `x`');
    }

    public function test_an_upload_turns_into_its_path_and_anything_else_is_refused(): void
    {
        $this->files->uploads = ['u1' => 'kabinet/uploads/u1.csv'];
        $action = Action::record('a', fn () => null)->field(FileInput::make('file'));

        $this->assertSame(['file' => 'kabinet/uploads/u1.csv'], $action->received(['file' => ['upload' => 'u1']], (object) ['id' => 1], 'resources/x/actions/a'));

        $this->expectException(ValidationError::class);
        $action->received(['file' => ['upload' => 'u2']], (object) ['id' => 1], 'resources/x/actions/a');
    }
}
