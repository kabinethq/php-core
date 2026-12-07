<?php

namespace Kabinet\Table;

use Kabinet\Backend;

/**
 * `filter[trashed]=with` lists deleted records too, `only` lists just them; without it a list shows
 * live records only. For a soft-deleting model.
 */
final class TrashedFilter extends SelectFilter
{
    public static function make(string $key = 'trashed'): static
    {
        return parent::make($key)->label('Deleted')->options(['with' => 'With deleted', 'only' => 'Only deleted']);
    }

    /** The client knows it as a plain select. */
    public function schema(string $resource): array
    {
        return [...parent::schema($resource), 'component' => 'SelectFilter'];
    }

    /** Not in a group: a soft-deleting model hides deleted rows on the whole query, which only it can lift. */
    public function narrow(object $query, mixed $value, object $user, array $depends): void
    {
        $this->apply($query, $value, $user, $depends);
    }

    public function apply(object $query, mixed $value, object $user, array $depends): void
    {
        Backend::queries()->trashed($query, $this->listed($value, $depends));
    }
}
