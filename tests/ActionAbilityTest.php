<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use Kabinet\Form\CheckboxList;
use Kabinet\Form\FileInput;
use Kabinet\Form\KeyValueInput;
use Kabinet\Form\RelationshipSelect;
use LogicException;
use PHPUnit\Framework\TestCase;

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

    public function test_a_file_goes_with_a_standalone_action_only(): void
    {
        Action::standalone('a', fn () => null)->field(FileInput::make('file'))->validate('Resource `x`');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `x` action `a` field `file`: a file goes with a standalone action only.');
        Action::record('a', fn () => null)->field(FileInput::make('file'))->validate('Resource `x`');
    }

    public function test_multipart_text_turns_back_into_lists_and_pairs(): void
    {
        $action = Action::standalone('a', fn () => null)->field(KeyValueInput::make('meta'))->field(CheckboxList::make('tags'));

        $this->assertSame(['meta' => ['a' => '1'], 'tags' => ['x', 'y']], $action->fromText(['meta' => '{"a":"1"}', 'tags' => '["x","y"]']));
    }
}
