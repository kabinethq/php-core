<?php

namespace Kabinet\Tests;

use Closure;
use Kabinet\Backend;
use Kabinet\Form\Form;
use Kabinet\Infolist\Infolist;
use Kabinet\Infolist\TextEntry;
use Kabinet\Kabinet;
use Kabinet\Ports\Access;
use Kabinet\RecordPage;
use Kabinet\Resource;
use Kabinet\Scope;
use Kabinet\Source\Finds;
use Kabinet\Source\Lists;
use Kabinet\Source\Page;
use Kabinet\Table\Column;
use Kabinet\Table\ListQuery;
use Kabinet\Table\NumberColumn;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;

/** A value that links to another resource's record (`link`), and where a row itself opens (`opens`). */
final class RecordLinkTest extends TestCase
{
    /** @var list<string> */
    public static array $denied = [];

    public static bool $hasView = true;

    protected function setUp(): void
    {
        parent::setUp();
        self::$denied = [];
        self::$hasView = true;
        $access = $this->createStub(Access::class);
        $access->method('allows')->willReturnCallback(fn (object $user, string $ability) => ! in_array($ability, self::$denied, true));
        Backend::use(
            $this->records, $this->queries, $this->createStub(\Kabinet\Ports\Relations::class), $access, $this->files,
            $this->createStub(\Kabinet\Ports\Queue::class), $this->createStub(\Kabinet\Ports\Events::class), $this->createStub(\Kabinet\Ports\Notifications::class),
        );
    }

    public function test_a_reference_links_to_the_record_it_names(): void
    {
        $column = fn (?string $opens = null) => TextColumn::make('warehouse')->to(Warehouses::class, 'name')->link(opens: $opens);
        $link = fn (string $opens) => ['resource' => 'warehouses', 'record' => 'kyiv', 'opens' => $opens];

        $this->assertSame(['values' => ['warehouse' => 'Kyiv'], 'links' => ['warehouse' => $link('view')]], $this->row($column(), ['warehouse' => 'kyiv']));
        $this->assertSame($link('edit'), $this->row($column('edit'), ['warehouse' => 'kyiv'])['links']['warehouse']);
        $this->assertSame($link('stock'), $this->row($column('stock'), ['warehouse' => 'kyiv'])['links']['warehouse']);
        $this->assertArrayNotHasKey('links', $this->row($column(), ['warehouse' => 'nowhere']));
        $this->assertArrayNotHasKey('links', $this->row($column(), ['warehouse' => null]));
    }

    public function test_a_text_of_a_relation_links_by_itself_once_the_resource_is_registered(): void
    {
        $link = fn (Column $column) => $this->row($column->to(Warehouses::class, 'name'), ['warehouse' => 'kyiv'])['links']['warehouse'] ?? null;
        (new Kabinet)->resource(Warehouses::class);

        $this->assertSame(['resource' => 'warehouses', 'record' => 'kyiv', 'opens' => 'view'], $link(TextColumn::make('warehouse')));
        $this->assertNull($link(TextColumn::make('warehouse')->link(false)));
        $this->assertNull($link(TextColumn::make('warehouse')->url(fn () => '/')), 'its own address wins');
        $this->assertNull($link(NumberColumn::make('warehouse')));

        self::$denied = ['view'];
        $this->assertNull($link(TextColumn::make('warehouse')));
    }

    public function test_a_related_record_is_of_the_resource_of_its_model(): void
    {
        $this->assertNull(Scope::resourceOf(new \ArrayObject));
        $first = new class extends Resource
        {
            public const MODEL = \ArrayObject::class;

            public const NAME = 'lists';

            public function table(): Table
            {
                return Table::make();
            }
        };
        Scope::register($first);

        $this->assertSame($first::class, Scope::resourceOf(new \ArrayObject));
        $this->assertSame($first::class, Scope::resourceOf(new class extends \ArrayObject {}), "an ORM's proxy");
    }

    public function test_a_link_goes_only_where_the_user_may(): void
    {
        $opens = fn (?string $opens) => $this->row($this->computed($opens), [])['links']['place']['opens'] ?? null;

        self::$denied = ['update'];
        $this->assertSame('view', $opens('edit'), 'who may not edit sees the view page');
        $this->assertNull($opens('secret'), 'a record page the user may not open');

        self::$denied = ['view'];
        $this->assertNull($opens(null));
        self::$denied = ['viewAny'];
        $this->assertNull($opens(null));

        self::$denied = [];
        self::$hasView = false;
        $this->assertSame('edit', $opens(null), 'without an infolist a record opens in its form');
    }

    public function test_a_view_page_links_too(): void
    {
        $entry = TextEntry::make('place')->computed(fn () => 'Kyiv')->link(Warehouses::class, fn () => Warehouses::record());

        $read = Infolist::make([$entry])->read(new \stdClass, [], $this->user);

        $this->assertSame(['place' => ['resource' => 'warehouses', 'record' => 'kyiv', 'opens' => 'view']], $read['links']);
    }

    #[DataProvider('mistakes')]
    public function test_a_link_to_nowhere_fails_the_boot(Closure $column, string $message): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($message);
        Table::make()->columns([$column()])->validate('Test', Form::make([]));
    }

    public static function mistakes(): array
    {
        return [
            'no record' => [fn () => TextColumn::make('name')->link(Warehouses::class), 'needs the record it opens'],
            'a computed column without a record' => [fn () => TextColumn::make('client.name')->computed(fn () => '')->link(Warehouses::class), 'needs the record it opens'],
            'no resource' => [fn () => TextColumn::make('client.name')->link(), 'needs the resource it opens'],
            'no such page' => [fn () => TextColumn::make('client.name')->link(Warehouses::class, opens: 'finance'), '`opens` names `finance`'],
            'a url too' => [fn () => TextColumn::make('client.name')->link(Warehouses::class)->url(fn () => '/'), 'either `link` or `url`'],
        ];
    }

    public function test_a_table_says_where_its_rows_open(): void
    {
        $this->assertArrayNotHasKey('opens', Table::make()->schema('test'));
        $this->assertSame('stock', Table::make()->opens('stock')->schema('test')['opens']);

        (new Warehouses)->checkOpens('Test', 'stock');
        self::$hasView = false;
        (new Kabinet)->resource(Warehouses::class)->validate();
        $this->expectExceptionMessage('`opens` names `view`');
        (new Warehouses)->checkOpens('Test', 'view');
    }

    private function computed(?string $opens): TextColumn
    {
        return TextColumn::make('place')->computed(fn () => 'Kyiv')->link(Warehouses::class, fn () => Warehouses::record(), $opens);
    }

    private function row(Column $column, array $attributes): array
    {
        $table = Table::make()->columns([$column]);

        return $table->row((object) $attributes, $attributes, $table->titles([$attributes], $this->user), $this->user);
    }
}

final class Warehouses extends Resource
{
    public const NAME = 'warehouses';

    public const LABEL = 'Warehouses';

    public static function record(): object
    {
        return (object) ['code' => 'kyiv', 'name' => 'Kyiv'];
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('name')]);
    }

    public function infolist(): ?Infolist
    {
        return RecordLinkTest::$hasView ? Infolist::make([TextEntry::make('name')]) : null;
    }

    public function recordPages(): array
    {
        return [RecordPage::make('stock', 'Stock', []), RecordPage::make('secret', 'Secret', [])->authorize(fn () => false)];
    }

    public function source(): Lists
    {
        return new class implements Finds, Lists
        {
            public function list(ListQuery $query, object $user): Page
            {
                return new Page([Warehouses::record()]);
            }

            public function find(string $key, object $user): ?object
            {
                return $key === 'kyiv' ? Warehouses::record() : null;
            }

            public function findMany(array $keys, object $user): array
            {
                return in_array('kyiv', $keys, true) ? [Warehouses::record()] : [];
            }

            public function key(object $record): string
            {
                return $record->code;
            }

            public function values(object $record): array
            {
                return (array) $record;
            }
        };
    }
}
