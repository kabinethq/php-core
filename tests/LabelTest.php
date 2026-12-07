<?php

namespace Kabinet\Tests;

use Kabinet\Form\TextInput;
use Kabinet\Infolist\TextEntry;
use Kabinet\Label;
use Kabinet\Table\BooleanFilter;
use Kabinet\Table\TextColumn;
use PHPUnit\Framework\TestCase;

final class LabelTest extends TestCase
{
    public function test_underscores_become_spaces_and_the_first_letter_is_capital(): void
    {
        $this->assertSame('Unit price', Label::from('unit_price'));
    }

    public function test_a_dotted_key_reads_as_words(): void
    {
        $this->assertSame('Category name', Label::from('category.name'));
    }

    public function test_a_field_is_labelled_from_its_key(): void
    {
        $this->assertSame('Unit price', TextInput::make('unit_price')->schema('products')['props']['label']);
    }

    public function test_a_column_is_labelled_from_its_key(): void
    {
        $this->assertSame('Category name', TextColumn::make('category.name')->schema()['props']['label']);
    }

    public function test_a_filter_is_labelled_from_its_key(): void
    {
        $this->assertSame('In stock', BooleanFilter::make('in_stock')->schema('products')['props']['label']);
    }

    public function test_an_entry_is_labelled_from_its_key(): void
    {
        $this->assertSame('Created at', TextEntry::make('created_at')->schema()['props']['label']);
    }

    public function test_label_overrides_the_default(): void
    {
        $this->assertSame('Price', TextInput::make('unit_price')->label('Price')->schema('products')['props']['label']);
    }
}
