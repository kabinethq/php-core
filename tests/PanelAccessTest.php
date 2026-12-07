<?php

namespace Kabinet\Tests;

use Kabinet\Action;
use Kabinet\Form\TextInput;
use Kabinet\Metric\ValueMetric;
use Kabinet\Kabinet;
use LogicException;
use PHPUnit\Framework\TestCase;

final class PanelAccessTest extends TestCase
{
    public function test_a_panel_without_a_rule_fails_closed(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The panel has no access rule');

        (new Kabinet)->allows((object) []);
    }

    public function test_the_rule_decides_who_may_use_the_panel(): void
    {
        $kabinet = (new Kabinet)->allow(fn (object $user) => $user->staff);

        $this->assertTrue($kabinet->allows((object) ['staff' => true]));
        $this->assertFalse($kabinet->allows((object) ['staff' => false]));
    }

    public function test_only_true_lets_a_user_in_not_a_truthy_value(): void
    {
        $kabinet = (new Kabinet)->allow(fn (object $user) => $user->staff);

        $this->assertFalse($kabinet->allows((object) ['staff' => 1]));
        $this->assertFalse($kabinet->allows((object) ['staff' => 'yes']));
    }

    public function test_every_gate_needs_a_real_true(): void
    {
        $user = (object) [];
        $truthy = fn () => 1;

        $this->assertFalse(TextInput::make('name')->visible($truthy)->isVisibleTo($user));
        $this->assertFalse(Action::bulk('archive', fn () => null)->authorize($truthy)->allows($user));
        $this->assertFalse(ValueMetric::make('total', fn () => 0)->authorize($truthy)->allows($user));
        // Read-only fails closed the other way: only a real `false` lets the user write.
        $this->assertTrue(TextInput::make('name')->readonly(fn () => 0)->isReadonlyFor($user));
    }
}
