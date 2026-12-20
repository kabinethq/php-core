<?php

namespace Kabinet\Tests;

use Kabinet\Infolist\TextEntry;
use LogicException;

/** A value's own link (`url`) and the labelled links after it (`links`). */
final class ValueLinksTest extends TestCase
{
    public function test_links_follow_the_value_with_their_labels(): void
    {
        $entry = TextEntry::make('phone')
            ->url(fn (object $client) => "tel:{$client->phone}")
            ->links(fn (object $client) => [
                ['label' => 'Telegram', 'url' => "https://t.me/{$client->phone}"],
                ['label' => 'Viber', 'url' => "viber://chat?number={$client->phone}"],
            ]);

        $this->assertSame([
            'url' => 'tel:+380501234567',
            'new_tab' => true,
            'links' => [
                ['label' => 'Telegram', 'url' => 'https://t.me/+380501234567'],
                ['label' => 'Viber', 'url' => 'viber://chat?number=+380501234567'],
            ],
        ], $entry->urlOf((object) ['phone' => '+380501234567']));
    }

    public function test_links_alone_leave_the_value_unlinked(): void
    {
        $entry = TextEntry::make('phone')->links(fn () => [['label' => 'Viber', 'url' => 'viber://chat?number=1']]);

        $this->assertSame(['new_tab' => true, 'links' => [['label' => 'Viber', 'url' => 'viber://chat?number=1']]], $entry->urlOf((object) []));
        $this->assertNull(TextEntry::make('phone')->links(fn () => [])->urlOf((object) []));
    }

    public function test_a_link_that_runs_script_is_refused(): void
    {
        $this->expectException(LogicException::class);

        TextEntry::make('phone')->links(fn () => [['label' => 'x', 'url' => 'javascript:alert(1)']])->urlOf((object) []);
    }
}
