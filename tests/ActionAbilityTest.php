<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use PHPUnit\Framework\TestCase;

/** Which policy ability an action checks on each record. */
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
}
