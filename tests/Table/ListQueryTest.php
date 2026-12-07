<?php

namespace Kabinet\Tests\Table;

use Kabinet\Table\ListQuery;
use Kabinet\Table\Table;
use PHPUnit\Framework\TestCase;

final class ListQueryTest extends TestCase
{
    public function test_an_empty_query_is_the_first_page_with_nothing_asked(): void
    {
        $list = ListQuery::of([]);

        $this->assertSame(1, $list->page);
        $this->assertNull($list->perPage);
        $this->assertNull($list->sort);
        $this->assertNull($list->search);
        $this->assertSame([], $list->filter);
    }

    public function test_page_and_per_page_are_read_from_text(): void
    {
        $list = ListQuery::of(['page' => '3', 'per_page' => '25']);

        $this->assertSame(3, $list->page);
        $this->assertSame(25, $list->perPage);
    }

    public function test_a_page_that_is_not_a_positive_integer_is_the_first(): void
    {
        foreach (['0', '-2', 'two', '1.5', ['2']] as $page) {
            $this->assertSame(1, ListQuery::of(['page' => $page])->page, json_encode($page));
        }
    }

    public function test_a_page_up_to_a_million_is_kept(): void
    {
        $this->assertSame(1_000_000, ListQuery::of(['page' => '1000000'])->page);
    }

    public function test_a_page_past_a_million_is_the_first(): void
    {
        $this->assertSame(1, ListQuery::of(['page' => '1000001'])->page);
    }

    public function test_per_page_up_to_100_is_kept(): void
    {
        $this->assertSame(100, ListQuery::of(['per_page' => '100'])->perPage);
    }

    public function test_per_page_out_of_range_is_the_tables_own(): void
    {
        foreach (['0', '101', 'all'] as $perPage) {
            $this->assertNull(ListQuery::of(['per_page' => $perPage])->perPage, $perPage);
        }
    }

    public function test_the_table_page_size_fills_in_for_an_absent_per_page(): void
    {
        $table = Table::make()->perPage(25);

        $this->assertSame(25, $table->pageSize(ListQuery::of([])));
        $this->assertSame(50, $table->pageSize(ListQuery::of(['per_page' => '50'])));
    }

    public function test_sort_and_search_are_read_as_text(): void
    {
        $list = ListQuery::of(['sort' => '-price', 'search' => 'desk']);

        $this->assertSame('-price', $list->sort);
        $this->assertSame('desk', $list->search);
    }

    public function test_sort_and_search_of_another_shape_are_absent(): void
    {
        $list = ListQuery::of(['sort' => ['price'], 'search' => ['desk']]);

        $this->assertNull($list->sort);
        $this->assertNull($list->search);
    }

    public function test_filter_is_a_map_of_filters(): void
    {
        $this->assertSame(['active' => 'true'], ListQuery::of(['filter' => ['active' => 'true']])->filter);
    }

    public function test_a_filter_list_or_text_is_absent(): void
    {
        $this->assertSame([], ListQuery::of(['filter' => ['x']])->filter);
        $this->assertSame([], ListQuery::of(['filter' => 'active'])->filter);
    }

    public function test_parse_reads_a_query_string_as_the_list_endpoint_does(): void
    {
        $list = ListQuery::parse('page=2&per_page=10&sort=-price&search=+desk+&filter[active]=true&filter[color]=');

        $this->assertSame(2, $list->page);
        $this->assertSame(10, $list->perPage);
        $this->assertSame('-price', $list->sort);
        $this->assertSame('desk', $list->search);
        $this->assertSame(['active' => 'true', 'color' => null], $list->filter);
    }

    public function test_parse_reads_a_blank_search_as_none(): void
    {
        $this->assertNull(ListQuery::parse('search=%20%20')->search);
    }
}
