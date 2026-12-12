<?php

namespace Kabinet;

use Closure;
use Kabinet\Source\Finds;
use LogicException;

/** Where a column's or an entry's value links (`Presentation::link`): a record of a resource, checked as that resource shows it. */
final class RecordLink
{
    /** One for every row: a resource holds no state of its own. */
    private ?Resource $target = null;

    private ?bool $hasView = null;

    /**
     * @param  class-string<Resource>|null  $resource  null: the one the column's `to` names
     * @param  (Closure(object): ?object)|null  $record  null: the record the column's relationship names
     */
    public function __construct(private readonly ?string $resource, private readonly ?Closure $record, private readonly ?string $opens) {}

    /** The resource it links to; `relationship` is the column's. */
    private function target(?Relationship $relationship): Resource
    {
        return $this->target ??= $this->resource === null ? $relationship->target() : new ($this->resource);
    }

    /** The startup check: a record to link to, of a resource that finds it, and a screen of it that exists. */
    public function validate(string $where, ?Relationship $relationship): void
    {
        if ($this->record === null && $relationship === null) {
            throw new LogicException("{$where}: `link` needs the record it opens: a relation's column (`client.email`), `to()`, or `record`.");
        }
        if ($this->resource === null && ! $relationship?->isReference()) {
            throw new LogicException("{$where}: `link` needs the resource it opens; only a column with `to()` has one already.");
        }
        $target = $this->target($relationship);
        if (! $target->source() instanceof Finds) {
            throw new LogicException("{$where}: `link` opens `".$target::NAME.'`, whose source has no keys (`Finds`).');
        }
        $target->checkOpens($where, $this->opens);
    }

    /**
     * The link for `user` from the row `record`, as the client gets it, or null: no record, or one they may not view.
     * `found`: the record a `to` reference names.
     *
     * @return array{resource: string, record: string, opens: string}|null
     */
    public function of(object $record, ?Relationship $relationship, ?object $found, object $user): ?array
    {
        $related = match (true) {
            $this->record !== null => ($this->record)($record),
            $relationship->isReference() => $found,
            default => $relationship->one($record),
        };
        $target = $this->target($relationship);
        if ($related === null || ! $target->viewableBy($user) || ! $target->allows($user, 'view', $related)) {
            return null;
        }
        $opens = $this->opensFor($target, $related, $user);

        return $opens === null ? null : ['resource' => $target::NAME, 'record' => $target->key($related), 'opens' => $opens];
    }

    /** `view`, `edit` or a record page the user may open; null: a record page they may not. */
    private function opensFor(Resource $target, object $related, object $user): ?string
    {
        $opens = $this->opens ?? 'view';
        if (! in_array($opens, ['view', 'edit'], true)) {
            return $target->recordPagesByName()[$opens]->allows($user, $related) ? $opens : null;
        }
        if (! ($this->hasView ??= $target->infolist() !== null)) {
            return 'edit';
        }

        return $opens === 'edit' && $target->allows($user, 'update', $related) ? 'edit' : 'view';
    }
}
