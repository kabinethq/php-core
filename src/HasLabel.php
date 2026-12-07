<?php

namespace Kabinet;

/** An enum the panel shows: each case's label is what people read, its value what the client sends. */
interface HasLabel
{
    public function label(): string;
}
