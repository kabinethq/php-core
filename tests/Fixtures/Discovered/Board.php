<?php

namespace Kabinet\Tests\Fixtures\Discovered;

use Kabinet\Page;

final class Board extends Page
{
    public const NAME = 'board';

    public const LABEL = 'Board';

    public function layout(): array
    {
        return [];
    }
}
