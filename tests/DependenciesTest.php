<?php

namespace Kabinet\Tests;

use Kabinet\Dependencies;
use LogicException;
use PHPUnit\Framework\TestCase;

final class DependenciesTest extends TestCase
{
    public function test_of_reads_only_the_declared_parents(): void
    {
        $this->assertSame(['country' => 'ua'], Dependencies::of(['country' => 'ua', 'city' => 'kyiv'], ['country']));
    }

    public function test_of_reads_an_integer_as_its_text(): void
    {
        $this->assertSame(['category_id' => '3'], Dependencies::of(['category_id' => 3], ['category_id']));
    }

    public function test_of_drops_blank_lists_and_booleans(): void
    {
        $values = ['a' => '', 'b' => ['1'], 'c' => true, 'd' => null];

        $this->assertSame([], Dependencies::of($values, ['a', 'b', 'c', 'd']));
    }

    public function test_of_reads_nothing_from_something_other_than_a_map(): void
    {
        $this->assertSame([], Dependencies::of('country=ua', ['country']));
    }

    public function test_a_graph_without_cycles_passes(): void
    {
        Dependencies::validate(['country' => [], 'region' => ['country'], 'city' => ['country', 'region']], 'Form', 'field');

        $this->addToAssertionCount(1);
    }

    public function test_a_reference_to_an_unknown_key_fails(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Form field `city`: no field `country` to depend on.');

        Dependencies::validate(['city' => ['country']], 'Form', 'field');
    }

    public function test_a_key_that_depends_on_itself_fails(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Table filter `a`: depends on itself through `a` → `a`.');

        Dependencies::validate(['a' => ['a']], 'Table', 'filter');
    }

    public function test_a_longer_cycle_names_its_path(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Form field `a`: depends on itself through `a` → `b` → `c` → `a`.');

        Dependencies::validate(['a' => ['b'], 'b' => ['c'], 'c' => ['a']], 'Form', 'field');
    }
}
