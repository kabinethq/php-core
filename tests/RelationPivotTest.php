<?php

namespace Kabinet\Tests;

use Kabinet\Backend;
use Kabinet\Block;
use Kabinet\Extension;
use Kabinet\Form\NumberInput;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\Toggle;
use Kabinet\Kabinet;
use Kabinet\Ports\Events;
use Kabinet\Ports\Notifications;
use Kabinet\Ports\Queue;
use Kabinet\Ports\Relations;
use Kabinet\Tests\Fakes\FakeAccess;
use Kabinet\Tests\Fixtures\Products;
use LogicException;

/** A many-to-many relation manager's link fields (`Block::relation(pivot: …)`) are checked at boot. */
final class RelationPivotTest extends TestCase
{
    /** `parts` of a product: what the backend says the relation is. */
    private function parts(bool $links, bool $pivot): void
    {
        $relations = $this->createStub(Relations::class);
        $relations->method('many')->willReturn(['model' => 'Product', 'links' => $links, 'foreign_key' => $links ? null : 'product_id', 'pivot' => $pivot]);
        Backend::use($this->records, $this->queries, $relations, new FakeAccess, $this->files,
            $this->createStub(Queue::class), $this->createStub(Events::class), $this->createStub(Notifications::class));
    }

    private function kabinet(array $pivot): Kabinet
    {
        return (new Kabinet)->resource(Products::class)
            ->extend(Products::class, fn (Extension $e) => $e->blocks('edit', Block::relation('parts', 'products', pivot: $pivot)))
            ->validate();
    }

    public function test_the_relation_block_lists_its_pivot_fields_in_the_schema(): void
    {
        $this->parts(links: true, pivot: true);
        $edit = $this->kabinet([Toggle::make('virtual'), NumberInput::make('quantity')->min(1)->max(255)])
            ->registeredResource('products')->extendedPages()['edit'];

        $this->assertSame(['virtual', 'quantity'], array_map(fn ($field) => $field->key, end($edit)['relation']['pivot']));
    }

    public function test_pivot_fields_need_a_many_to_many_relation(): void
    {
        $this->parts(links: false, pivot: false);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('`pivot` belongs to a many-to-many relation, and `parts` owns its records');

        $this->kabinet([Toggle::make('virtual')]);
    }

    public function test_pivot_fields_need_links_that_hold_values(): void
    {
        $this->parts(links: true, pivot: false);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("relation `parts`'s links keep no values of their own (pivot columns) in this backend");

        $this->kabinet([Toggle::make('virtual')]);
    }

    public function test_a_pivot_field_picks_no_records(): void
    {
        $this->parts(links: true, pivot: true);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('pivot field `supplier_id` picks records or files');

        $this->kabinet([RelationshipSelect::make('supplier_id')->relationship('supplier', 'name')]);
    }
}
