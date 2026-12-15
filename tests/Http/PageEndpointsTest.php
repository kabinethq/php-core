<?php

namespace Kabinet\Tests\Http;

use InvalidArgumentException;
use Kabinet\Block;
use Kabinet\Http\Api;
use Kabinet\Http\HttpError;
use Kabinet\Http\Request;
use Kabinet\Http\Response;
use Kabinet\Kabinet;
use Kabinet\Page;
use Kabinet\Tests\TestCase;

/** A page's own component and the endpoints it talks to, for whoever may open the page. */
final class PageEndpointsTest extends TestCase
{
    public function test_a_component_block_reaches_the_client_and_its_endpoints_answer_by_method(): void
    {
        $api = new Api((new Kabinet)->page(LibraryPage::class)->validate());

        $schema = $api->page(new Request($this->user), 'library')->data;
        $this->assertSame([['type' => 'component', 'component' => 'acme/Library', 'props' => ['page' => 'library']]], $schema['layout']);

        $this->assertSame(['files' => []], $api->pageGet(new Request($this->user), 'library', 'files')->data);
        $this->assertSame(201, $api->pagePost(new Request($this->user), 'library', 'upload')->status);
        $this->assertStatus(404, fn () => $api->pageGet(new Request($this->user), 'library', 'upload'));
        $this->assertStatus(404, fn () => $api->pagePost(new Request($this->user), 'library', 'files'));
    }

    public function test_who_may_not_open_the_page_may_not_call_it(): void
    {
        LibraryPage::$open = false;
        try {
            $api = new Api((new Kabinet)->page(LibraryPage::class)->validate());
            $this->assertStatus(403, fn () => $api->pageGet(new Request($this->user), 'library', 'files'));
        } finally {
            LibraryPage::$open = true;
        }
    }

    public function test_a_component_is_named_vendor_slash_component(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Block::component('Library');
    }

    private function assertStatus(int $status, \Closure $call): void
    {
        try {
            $call();
            $this->fail("Expected {$status}.");
        } catch (HttpError $error) {
            $this->assertSame($status, $error->status);
        }
    }
}

final class LibraryPage extends Page
{
    public const NAME = 'library';

    public const LABEL = 'Library';

    public static bool $open = true;

    public function layout(): array
    {
        return [Block::component('acme/Library', ['page' => self::NAME])];
    }

    public function endpoints(): array
    {
        return [
            'GET files' => fn () => Response::json(['files' => []]),
            'POST upload' => fn () => Response::json([], 201),
        ];
    }

    public function allows(object $user): bool
    {
        return self::$open;
    }
}
