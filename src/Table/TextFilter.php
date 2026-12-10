<?php

namespace Kabinet\Table;

use InvalidArgumentException;
use Kabinet\Backend;

/** `filter[phone]=…`: free text, by default the column equal to it; `query` searches it the app's own way. */
class TextFilter extends Filter
{
    public function parse(mixed $value, array $depends): string
    {
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('Must be text.');
        }

        return trim($value);
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        $text = $this->parse($value, $depends);
        $this->where($query, $text, fn () => Backend::queries()->where($query, $this->key, '=', $text));
    }
}
