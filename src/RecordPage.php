<?php

namespace Kabinet;

use Closure;
use InvalidArgumentException;

/**
 * A page of a resource's record besides its view and edit pages, such as a client's finances at
 * `/resources/clients/{id}/finance`, built of blocks as the view page is. Nothing links to it by itself:
 * an action opens it (`Effect::open(…, page: 'finance')`), so the app decides who sees the way there.
 */
final class RecordPage
{
    /** @var (Closure(object, object): bool)|null */
    private ?Closure $authorize = null;

    /** @param  list<array>  $blocks */
    private function __construct(public readonly string $name, public readonly string $label, public readonly array $blocks) {}

    /** @param  list<array>  $blocks */
    public static function make(string $name, string $label, array $blocks): self
    {
        preg_match('/^[a-z0-9_-]+$/', $name) && ! in_array($name, ['index', 'create', 'view', 'edit'], true)
            || throw new InvalidArgumentException("Record page `{$name}`: a name is lowercase letters, digits, `_` and `-`, and not `index`, `create`, `view` or `edit`.");

        return new self($name, $label, $blocks);
    }

    /**
     * Who may open it, besides viewing the record: its address can be typed, whatever the actions show.
     *
     * @param  Closure(object, object): bool  $authorize  takes the user and the record
     */
    public function authorize(Closure $authorize): self
    {
        $this->authorize = $authorize;

        return $this;
    }

    public function allows(object $user, object $record): bool
    {
        return $this->authorize === null || ($this->authorize)($user, $record);
    }
}
