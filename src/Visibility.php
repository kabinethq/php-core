<?php

namespace Kabinet;

use Closure;

/**
 * Who may see a field, column or filter, such as `->visible(fn (User $user) => $user->role === Role::Editor)`.
 *
 * Hidden means absent for that user: not in the schema, rows, records, summaries, sorting, filters
 * or input. `Form::for` and `Table::for` drop what a user may not see before anything else reads
 * them.
 */
trait Visibility
{
    /** @var (Closure(object): bool)|null */
    private ?Closure $visible = null;

    /** @param  Closure(object): bool  $visible  takes the user */
    public function visible(Closure $visible): static
    {
        $this->visible = $visible;

        return $this;
    }

    public function isVisibleTo(object $user): bool
    {
        return $this->visible === null || ($this->visible)($user) === true;
    }
}
