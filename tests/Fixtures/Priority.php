<?php

namespace Kabinet\Tests\Fixtures;

use Kabinet\HasLabel;

enum Priority: int implements HasLabel
{
    case Low = 1;
    case High = 2;

    public function label(): string
    {
        return $this->name;
    }
}
