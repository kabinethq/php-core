<?php

namespace Kabinet\Table;

use InvalidArgumentException;
use Kabinet\Backend;

/** `filter[active]=true`. */
class BooleanFilter extends Filter
{
    public function parse(mixed $value, array $depends): bool
    {
        // Exactly the JSON words, as Rust parses them: not "1", not "TRUE".
        return match ($value) {
            'true', true => true,
            'false', false => false,
            default => throw new InvalidArgumentException('Must be true or false.'),
        };
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        $bool = $this->parse($value, $depends);
        $this->where($query, $bool, fn () => Backend::queries()->where($query, $this->key, '=', $bool));
    }
}
