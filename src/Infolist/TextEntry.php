<?php

namespace Kabinet\Infolist;

/** Text. A related record's links to that record (`Presentation::link`). */
class TextEntry extends Entry
{
    protected function linksItself(): bool
    {
        return true;
    }
}
