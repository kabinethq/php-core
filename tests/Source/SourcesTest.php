<?php

namespace Kabinet\Tests\Source;

use Kabinet\Backend;
use Kabinet\Form\Form;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\TextInput;
use Kabinet\Http\Api;
use Kabinet\Http\HttpError;
use Kabinet\Http\Request;
use Kabinet\Key;
use Kabinet\Kabinet;
use Kabinet\Resource;
use Kabinet\Source\ArraySource;
use Kabinet\Source\Finds;
use Kabinet\Source\Lists;
use Kabinet\Source\Page;
use Kabinet\Source\Writes;
use Kabinet\Table\BooleanFilter;
use Kabinet\Table\ListQuery;
use Kabinet\Table\NumberColumn;
use Kabinet\Table\SelectFilter;
use Kabinet\Table\Summary;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use Kabinet\Tests\TestCase;
use Kabinet\Validation\ValidationError;
use LogicException;

/** Resources over sources of their own: what they implement is what they can do. */
final class SourcesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // A custom record's version is signed, as a model's is.
        Backend::sign('test');
    }

    public function test_an_array_source_searches_sorts_pages_and_sums_in_memory(): void
    {
        $source = ArraySource::of(fn () => [
            ['name' => 'Desk', 'total' => 30],
            (object) ['name' => 'Lamp', 'total' => 10],
            ['name' => 'Desk lamp', 'total' => 20],
        ]);
        $query = fn (array $list) => new ListQuery(...[
            'perPage' => 2, 'searchable' => ['name'], 'summaries' => ['total' => [Summary::Sum, Summary::Avg]], ...$list,
        ]);

        $page = $source->list($query(['sort' => '-total']), $this->user);
        $this->assertSame([['name' => 'Desk', 'total' => 30], ['name' => 'Desk lamp', 'total' => 20]], $page->records);
        $this->assertSame(3, $page->total);
        $this->assertSame(['total' => ['sum' => 60, 'avg' => 20.0]], $page->summaries, 'over every row, not the page');

        $searched = $source->list($query(['search' => 'LAMP', 'sort' => 'total', 'page' => 2, 'perPage' => 1]), $this->user);
        $this->assertSame([['name' => 'Desk lamp', 'total' => 20]], $searched->records);
        $this->assertSame(2, $searched->total);

        $this->assertCount(3, $source->list($query(['perPage' => null]), $this->user)->records, 'no pages: every row');
        $this->assertSame(['total' => ['sum' => null, 'avg' => null]], $source->list($query(['search' => 'chair']), $this->user)->summaries);
    }

    public function test_a_composed_key_gives_back_any_parts(): void
    {
        foreach ([['acme'], ['acme:inc', '2026-12'], ['a/b c', '%3A', ''], ['ключ', "new\nline"]] as $parts) {
            $key = Key::compose(...$parts);
            $this->assertSame($parts, Key::parts($key));
        }
        $this->assertSame('acme%3Ainc:2026-12', Key::compose('acme:inc', '2026-12'));
    }

    public function test_a_source_that_only_lists_has_rows_without_keys(): void
    {
        $api = $this->api(Report::class);

        $schema = $api->schema($this->request(), 'report')->data;
        $this->assertFalse($schema['can']['create']);
        $this->assertFalse($schema['table']['keyed']);
        $this->assertFalse($schema['table']['paginated']);

        $list = $api->index($this->request(['filter' => ['paid' => 'true'], 'sort' => '-total']), 'report')->data;
        $this->assertEquals([(object) ['customer' => 'Ann', 'total' => 30], (object) ['customer' => 'Bob', 'total' => 20]], array_column($list['data'], 'values'));
        $this->assertSame([['values'], ['values']], array_map(array_keys(...), $list['data']), 'no id, version or can');
        $this->assertSame(['page' => 1, 'per_page' => 2, 'filtered' => 2, 'last_page' => 1, 'total' => 2], $list['meta']);
        $this->assertTrue(Report::$paid, 'the source got the filter as a bool');
    }

    public function test_a_source_that_only_lists_refuses_what_it_cannot_do(): void
    {
        $api = $this->api(Report::class);
        $refusals = [
            404 => [fn () => $api->show($this->request(), 'report', '1'), fn () => $api->destroy($this->request(), 'report', '1'), fn () => $api->update($this->request(content: '{"values":{}}'), 'report', '1')],
            405 => [fn () => $api->store($this->request(content: '{"values":{}}'), 'report')],
        ];
        foreach ($refusals as $status => $calls) {
            foreach ($calls as $call) {
                try {
                    $call();
                    $this->fail("Expected {$status}.");
                } catch (HttpError $error) {
                    $this->assertSame($status, $error->status);
                }
            }
        }
    }

    public function test_a_custom_filter_value_is_checked_before_the_source_sees_it(): void
    {
        try {
            $this->api(Report::class)->index($this->request(['filter' => ['paid' => 'yes'], 'sort' => 'nope']), 'report');
            $this->fail('Expected a 422.');
        } catch (ValidationError $invalid) {
            $this->assertSame(['filter.paid', 'sort'], array_keys($invalid->errors()));
        }
    }

    public function test_a_standalone_action_gets_the_query_parsed_as_the_list_does(): void
    {
        $report = new Report;
        $query = $report->listed($this->user, ListQuery::of(['filter' => ['paid' => 'true']]));

        $this->assertTrue($query->filter['paid']);
        $report->list($this->user, $query);
        $this->assertTrue(Report::$paid, 'read again as it is');
    }

    public function test_a_list_without_pages_is_refused_over_the_limit_not_cut(): void
    {
        Report::$rows = Page::LIMIT + 1;
        try {
            $this->expectException(ValidationError::class);
            $this->api(Report::class)->index($this->request(), 'report');
        } finally {
            Report::$rows = 0;
        }
    }

    public function test_a_source_that_finds_opens_its_records_but_writes_nothing(): void
    {
        $api = $this->api(Warehouses::class);

        $record = $api->show($this->request(), 'warehouses', Key::compose('eu', 'kyiv'))->data;
        $this->assertSame('eu:kyiv', $record['id']);
        $this->assertEquals((object) ['name' => 'Kyiv'], $record['values']);
        $this->assertSame(['update' => false, 'delete' => false], $record['can']);
        $this->assertNotEmpty($record['version']);

        $this->expectExceptionObject(new HttpError(405));
        $api->update($this->request(content: '{"values":{}}'), 'warehouses', 'eu:kyiv');
    }

    public function test_a_custom_source_creates_from_checked_values(): void
    {
        $api = $this->api(Warehouses::class, Shipments::class);

        $created = $api->store($this->request(content: '{}', input: ['values' => ['title' => 'Box', 'warehouse' => 'eu:lviv', 'unknown' => 1]]), 'shipments');
        $this->assertSame(201, $created->status);
        $this->assertSame([['title' => 'Box', 'warehouse' => 'eu:lviv']], Shipments::$created);

        try {
            $api->store($this->request(content: '{}', input: ['values' => ['title' => 'Box', 'warehouse' => 'eu:nowhere']]), 'shipments');
            $this->fail('Expected a 422.');
        } catch (ValidationError $invalid) {
            $this->assertSame(['warehouse'], array_keys($invalid->errors()), 'only a record the other source finds');
        }
    }

    public function test_a_column_shows_another_sources_records_from_one_find_many(): void
    {
        Warehouses::$findMany = 0;
        $list = $this->api(Warehouses::class, Shipments::class)->index($this->request(), 'shipments')->data;

        $this->assertSame(['Kyiv', 'Lviv', 'Kyiv', null], array_map(fn (array $row) => $row['values']->warehouse, $list['data']));
        $this->assertSame(1, Warehouses::$findMany);
    }

    public function test_a_custom_source_has_nothing_that_needs_a_model(): void
    {
        $this->expectException(LogicException::class);
        (new Kabinet)->resource(ModelFilterReport::class)->validate();
    }

    public function test_a_source_that_writes_finds_its_records(): void
    {
        $this->expectExceptionMessage('writes or deletes records it can\'t find');
        (new Kabinet)->resource(KeylessWrites::class)->validate();
    }

    /** @param  class-string<Resource>  ...$resources */
    private function api(string ...$resources): Api
    {
        $kabinet = new Kabinet;
        foreach ($resources as $resource) {
            $kabinet->resource($resource);
        }

        return new Api($kabinet->validate());
    }

    private function request(array $query = [], string $content = '', array $input = []): Request
    {
        return new Request($this->user, query: $query, input: $input, content: $content);
    }
}

/** Sales by customer, from one grouped query: rows without keys. */
final class Report extends Resource
{
    public const NAME = 'report';

    public const LABEL = 'Report';

    public static ?bool $paid = null;

    /** Rows past the two real ones, to go over the limit. */
    public static int $rows = 0;

    public function table(): Table
    {
        return Table::make()
            ->columns([TextColumn::make('customer'), NumberColumn::make('total')->sortable()])
            ->filters([BooleanFilter::make('paid')])
            ->paginated(false);
    }

    public function source(): Lists
    {
        return ArraySource::of(function (ListQuery $query) {
            self::$paid = $query->filter['paid'] ?? null;

            return [
                ['customer' => 'Bob', 'total' => 20],
                ['customer' => 'Ann', 'total' => 30],
                ...array_fill(0, self::$rows, ['customer' => 'Eve', 'total' => 1]),
            ];
        });
    }
}

final class Warehouse
{
    public function __construct(public readonly string $region, public readonly string $city, public readonly string $name) {}
}

/** Warehouses keyed by region and city: they open and others select them, but don't change. */
final class Warehouses extends Resource
{
    public const NAME = 'warehouses';

    public const LABEL = 'Warehouses';

    public static int $findMany = 0;

    public function form(): Form
    {
        return Form::make([TextInput::make('name')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('name')->searchable()]);
    }

    public function source(): Lists
    {
        return new class implements Finds, Lists
        {
            public function list(ListQuery $query, object $user): Page
            {
                return new Page(self::all());
            }

            public function find(string $key, object $user): ?object
            {
                return array_values(array_filter(self::all(), fn (Warehouse $warehouse) => $this->key($warehouse) === $key))[0] ?? null;
            }

            public function findMany(array $keys, object $user): array
            {
                Warehouses::$findMany++;

                return array_values(array_filter(self::all(), fn (Warehouse $warehouse) => in_array($this->key($warehouse), $keys, true)));
            }

            public function key(object $record): string
            {
                return Key::compose($record->region, $record->city);
            }

            public function values(object $record): array
            {
                return ['name' => $record->name];
            }

            /** @return list<Warehouse> */
            private static function all(): array
            {
                return [new Warehouse('eu', 'kyiv', 'Kyiv'), new Warehouse('eu', 'lviv', 'Lviv')];
            }
        };
    }
}

final class Shipment
{
    public function __construct(public readonly string $title, public readonly ?string $warehouse) {}
}

/** Shipments that name a warehouse of the other source, and are only ever created. */
final class Shipments extends Resource
{
    public const NAME = 'shipments';

    public const LABEL = 'Shipments';

    /** @var list<array> */
    public static array $created = [];

    public function form(): Form
    {
        return Form::make([TextInput::make('title')->required(), RelationshipSelect::make('warehouse')->to(Warehouses::class, 'name')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title'), TextColumn::make('warehouse')->to(Warehouses::class, 'name')]);
    }

    public function source(): Lists
    {
        return new class implements Finds, Lists, Writes
        {
            public function list(ListQuery $query, object $user): Page
            {
                return new Page([new Shipment('A', 'eu:kyiv'), new Shipment('B', 'eu:lviv'), new Shipment('C', 'eu:kyiv'), new Shipment('D', 'eu:gone')]);
            }

            public function find(string $key, object $user): ?object
            {
                return null;
            }

            public function findMany(array $keys, object $user): array
            {
                return [];
            }

            public function key(object $record): string
            {
                return $record->title;
            }

            public function values(object $record): array
            {
                return get_object_vars($record);
            }

            public function create(array $values, object $user): object
            {
                Shipments::$created = [$values];

                return new Shipment($values['title'], $values['warehouse']);
            }

            public function update(object $record, array $values, object $user): void {}
        };
    }
}

/** A filter that narrows a model's query, on a source that has none: a boot error. */
final class ModelFilterReport extends Resource
{
    public const NAME = 'model-filter-report';

    public const LABEL = 'Report';

    public function table(): Table
    {
        return Table::make()->filters([SelectFilter::make('category_id')->relationship('category', 'name')]);
    }

    public function source(): Lists
    {
        return ArraySource::of(fn () => []);
    }
}

/** Writes without keys: nothing to answer a create with, nothing to update. */
final class KeylessWrites extends Resource
{
    public const NAME = 'keyless-writes';

    public const LABEL = 'Keyless';

    public function table(): Table
    {
        return Table::make();
    }

    public function source(): Lists
    {
        return new class implements Lists, Writes
        {
            public function list(ListQuery $query, object $user): Page
            {
                return new Page([]);
            }

            public function create(array $values, object $user): object
            {
                return (object) $values;
            }

            public function update(object $record, array $values, object $user): void {}
        };
    }
}
