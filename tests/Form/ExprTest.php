<?php

namespace Kabinet\Tests\Form;

use Kabinet\Form\Expr;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ExprTest extends TestCase
{
    private const STATUS = ['field' => 'status'];

    public function test_a_field_reads_the_forms_value(): void
    {
        $this->assertSame('paid', Expr::evaluate(self::STATUS, ['status' => 'paid']));
    }

    public function test_a_missing_field_reads_as_null(): void
    {
        $this->assertNull(Expr::evaluate(self::STATUS, []));
    }

    public function test_a_value_is_itself(): void
    {
        $this->assertSame([1, 2], Expr::evaluate(['value' => [1, 2]], []));
    }

    public function test_eq_compares_strictly(): void
    {
        $eq = ['op' => 'eq', 'args' => [['field' => 'qty'], ['value' => 1]]];

        $this->assertTrue(Expr::evaluate($eq, ['qty' => 1]));
        $this->assertFalse(Expr::evaluate($eq, ['qty' => '1']));
    }

    public function test_in_looks_for_the_value_strictly_in_a_list(): void
    {
        $in = ['op' => 'in', 'args' => [self::STATUS, ['value' => ['paid', 'shipped']]]];

        $this->assertTrue(Expr::evaluate($in, ['status' => 'shipped']));
        $this->assertFalse(Expr::evaluate($in, ['status' => 'draft']));
    }

    public function test_in_over_something_other_than_a_list_is_false(): void
    {
        $this->assertFalse(Expr::evaluate(['op' => 'in', 'args' => [self::STATUS, ['value' => 'paid']]], ['status' => 'paid']));
    }

    public function test_filled_is_false_only_for_null_and_empty_text(): void
    {
        $filled = ['op' => 'filled', 'args' => [self::STATUS]];

        $this->assertFalse(Expr::evaluate($filled, ['status' => null]));
        $this->assertFalse(Expr::evaluate($filled, ['status' => '']));
        $this->assertTrue(Expr::evaluate($filled, ['status' => 0]));
        $this->assertTrue(Expr::evaluate($filled, ['status' => false]));
    }

    public function test_not_is_true_for_anything_but_true(): void
    {
        $not = fn (mixed $value) => Expr::evaluate(['op' => 'not', 'args' => [['value' => $value]]], []);

        $this->assertFalse($not(true));
        $this->assertTrue($not(false));
        $this->assertTrue($not(1));
    }

    public function test_and_holds_only_when_every_argument_is_true(): void
    {
        $and = fn (mixed ...$values) => Expr::evaluate(['op' => 'and', 'args' => array_map(fn ($value) => ['value' => $value], $values)], []);

        $this->assertTrue($and(true, true));
        $this->assertFalse($and(true, false));
        $this->assertFalse($and(true, 1));
        $this->assertTrue($and());
    }

    public function test_or_holds_when_some_argument_is_true(): void
    {
        $or = fn (mixed ...$values) => Expr::evaluate(['op' => 'or', 'args' => array_map(fn ($value) => ['value' => $value], $values)], []);

        $this->assertTrue($or(false, true));
        $this->assertFalse($or(false, 1));
        $this->assertFalse($or());
    }

    public function test_fields_lists_every_field_read_however_deep(): void
    {
        $expr = ['op' => 'and', 'args' => [
            ['op' => 'filled', 'args' => [['field' => 'email']]],
            ['op' => 'not', 'args' => [['op' => 'eq', 'args' => [self::STATUS, ['value' => 'draft']]]]],
        ]];

        $this->assertSame(['email', 'status'], Expr::fields($expr));
    }

    public function test_an_unknown_operator_is_malformed(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unknown expression {"op":"gt","args":[]}.');

        Expr::fields(['op' => 'gt', 'args' => []]);
    }

    public function test_a_tree_with_neither_field_value_nor_op_is_malformed(): void
    {
        $this->expectException(LogicException::class);

        Expr::fields(['status' => 'paid']);
    }

    public function test_a_binary_operator_takes_exactly_two_arguments(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`eq` takes 2 arguments');

        Expr::fields(['op' => 'eq', 'args' => [self::STATUS]]);
    }

    public function test_a_unary_operator_takes_exactly_one_argument(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`not` takes 1 arguments');

        Expr::fields(['op' => 'not', 'args' => [self::STATUS, self::STATUS]]);
    }

    public function test_args_must_be_a_list(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`and` takes a list of arguments');

        Expr::fields(['op' => 'and']);
    }

    public function test_a_malformed_argument_fails_the_whole_tree(): void
    {
        $this->expectException(LogicException::class);

        Expr::fields(['op' => 'or', 'args' => [self::STATUS, ['op' => 'xor', 'args' => []]]]);
    }
}
