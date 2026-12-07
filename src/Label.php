<?php

namespace Kabinet;

/** The label a field, column, filter or entry gets until `label()` says otherwise. */
final class Label
{
    /** `unit_price` is "Unit price", `category.name` "Category name". */
    public static function from(string $key): string
    {
        return ucfirst(str_replace(['_', '.'], ' ', $key));
    }
}
