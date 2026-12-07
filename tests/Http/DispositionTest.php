<?php

namespace Kabinet\Tests\Http;

use Kabinet\Http\Response;
use Kabinet\Tests\TestCase;

final class DispositionTest extends TestCase
{
    public function test_a_plain_name_is_only_quoted(): void
    {
        $this->assertSame('attachment; filename="products.csv"', Response::disposition('attachment', 'products.csv'));
    }

    public function test_a_non_ascii_name_gets_an_ascii_fallback_and_the_utf8_name(): void
    {
        $this->assertSame(
            "inline; filename=\"_ 2026.csv\"; filename*=UTF-8''%D0%97%D0%B2%D1%96%D1%82%202026.csv",
            Response::disposition('inline', 'Звіт 2026.csv'),
        );
    }

    public function test_quotes_and_backslashes_cannot_break_out_of_the_quoted_name(): void
    {
        $this->assertSame(
            "attachment; filename=\"a_b_.txt\"; filename*=UTF-8''a%22b%5C.txt",
            Response::disposition('attachment', 'a"b\\.txt'),
        );
    }
}
