<?php

namespace Kabinet;

use Closure;
use LogicException;

/**
 * A menu entry: a link to a resource (its list, a filtered list, a record or the create form), a page or an
 * address, or a group of entries. The panel builds the menu per user
 * (`Kabinet::menuFor`): a link to a resource the user may not open, a page they may not see, or an entry
 * whose `can` refuses them is left out, and so is a group left empty.
 */
final class Menu
{
    private ?string $icon = null;

    private ?int $sort = null;

    /** @var (Closure(object): bool)|null */
    private ?Closure $rule = null;

    /** @var list<self> a group's entries */
    private array $items = [];

    /** A group's address for `in`, steady while its label is translated or renamed; the label by default. */
    private string $key;

    /** @var array{filters?: array, record?: string, create?: true} where in its resource a resource link opens */
    private array $opens = [];

    /** @param  'group'|'resource'|'page'|'url'  $kind */
    private function __construct(private readonly string $kind, private string $label, private readonly string $target = '')
    {
        $this->key = $label;
    }

    /**
     * A link to a registered resource, with its `LABEL`, `ICON` and `SORT`.
     *
     * @param  class-string<\Kabinet\Resource>  $resource
     */
    public static function resource(string $resource): self
    {
        return (new self('resource', $resource::label(), $resource::NAME))->icon($resource::ICON)->sort($resource::SORT);
    }

    /**
     * A link to a registered page, with its `LABEL`, `ICON` and `SORT`.
     *
     * @param  class-string<Page>  $page
     */
    public static function page(string $page): self
    {
        return (new self('page', $page::label(), $page::NAME))->icon($page::ICON)->sort($page::SORT);
    }

    /**
     * Opens the resource's list with these filters set, as the filter controls would (`['status' => 'paid']`,
     * `['price' => ['min' => 5]]`); the user may change them.
     */
    public function filters(array $filters): self
    {
        return $this->opensIn('filters', $filters);
    }

    /** Opens one record: its view page, or its form when the resource has none. The record's own access decides there. */
    public function record(string|int $key): self
    {
        return $this->opensIn('record', (string) $key);
    }

    /** Opens the resource's create form; shown only to who may create. */
    public function create(): self
    {
        return $this->opensIn('create', true);
    }

    private function opensIn(string $where, mixed $value): self
    {
        if ($this->kind !== 'resource' || $this->opens !== []) {
            throw new LogicException("Menu: `{$this->label}`: only a resource link opens a filtered list, a record or the create form, and only one of them.");
        }
        $this->opens = [$where => $value];

        return $this;
    }

    /** A link to any address: a page outside the panel, or another site's (`https://…`), which opens in a new tab. */
    public static function link(string $label, string $url): self
    {
        // A `javascript:` address in a menu runs in the panel: only paths and web URLs. `//host` is another site.
        if (preg_match('~^(/(?!/)|https?://)~i', $url) !== 1) {
            throw new LogicException("Menu: the link `{$label}` goes to `{$url}`, not a path (`/…`) or an http(s) URL.");
        }

        return new self('url', $label, $url);
    }

    /**
     * A group of entries. `key` is where `in` finds it, when its label is translated or two groups share one:
     * `Menu::group(__('Shop'), key: 'shop')`.
     *
     * @param  list<self>  $items
     */
    public static function group(string $label, array $items = [], ?string $key = null): self
    {
        $group = (new self('group', $label))->add(...$items);
        $group->key = $key ?? $label;

        return $group;
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /** A name in the frontend's icon registry, such as Lucide's `package`. */
    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    /**
     * Where it sits among its siblings: lower first, equal ones in the order they were added. A group
     * without a sort of its own sorts as its lowest entry.
     */
    public function sort(int $sort): self
    {
        $this->sort = $sort;

        return $this;
    }

    /**
     * Who sees the entry, on top of the resource's or page's own access: `fn (User $user) => $user->is_admin`.
     *
     * @param  Closure(object): bool  $rule
     */
    public function can(Closure $rule): self
    {
        $this->rule = $rule;

        return $this;
    }

    /** Appends entries to this group. */
    public function add(self ...$items): self
    {
        if ($this->kind !== 'group') {
            throw new LogicException("Menu: `{$this->label}` is a link; only a group takes entries.");
        }
        array_push($this->items, ...$items);

        return $this;
    }

    /**
     * The group at `path` inside this one, by key, made when missing (labeled by its key until someone calls
     * `label`): `$menu->in('shop')->add(…)` lets several modules put their links into one group, whichever
     * of them runs first.
     */
    public function in(string ...$path): self
    {
        $group = $this;
        foreach ($path as $key) {
            $found = null;
            foreach ($group->items as $item) {
                if ($item->kind === 'group' && $item->key === $key) {
                    $found = $item;
                    break;
                }
            }
            if ($found === null) {
                $group->add($found = self::group($key));
            }
            $group = $found;
        }

        return $group;
    }

    /**
     * Gives the groups in this one, at any depth, the icon and sort `groups` holds for their key (`Kabinet::group`),
     * where they have none of their own.
     *
     * @internal the panel's (`Kabinet::menuFor`)
     *
     * @param  array<string, array{?string, int}>  $groups
     */
    public function style(array $groups): void
    {
        foreach ($this->items as $item) {
            if ($item->kind !== 'group') {
                continue;
            }
            if (isset($groups[$item->key])) {
                [$icon, $sort] = $groups[$item->key];
                $item->icon ??= $icon;
                $item->sort ??= $sort;
            }
            $item->style($groups);
        }
    }

    /**
     * This group's entries `user` may see, lowest first, as the bootstrap's `menu` lists them.
     *
     * @internal the panel's (`Kabinet::menuFor`)
     *
     * @return list<array>
     */
    public function entries(Kabinet $kabinet, object $user): array
    {
        return array_column($this->visible($kabinet, $user), 'entry');
    }

    /** @return list<array{entry: array, sort: int}> */
    private function visible(Kabinet $kabinet, object $user): array
    {
        $shown = [];
        foreach ($this->items as $item) {
            $node = $item->render($kabinet, $user);
            if ($node !== null) {
                $shown[] = $node;
            }
        }
        usort($shown, fn (array $a, array $b) => $a['sort'] <=> $b['sort']);

        return $shown;
    }

    /** @return array{entry: array, sort: int}|null */
    private function render(Kabinet $kabinet, object $user): ?array
    {
        if ($this->rule !== null && ($this->rule)($user) !== true) {
            return null;
        }
        $entry = ['label' => $this->label, ...($this->icon === null ? [] : ['icon' => $this->icon])];
        if ($this->kind === 'group') {
            $children = $this->visible($kabinet, $user);
            if ($children === []) {
                return null;
            }

            return ['entry' => $entry + ['items' => array_column($children, 'entry')], 'sort' => $this->sort ?? min(array_column($children, 'sort'))];
        }
        $target = match ($this->kind) {
            'resource' => $kabinet->registeredResource($this->target),
            'page' => $kabinet->registeredPage($this->target),
            'url' => null,
        };
        if ($target === null && $this->kind !== 'url') {
            throw new LogicException("Menu: the {$this->kind} `{$this->target}` is not registered on the panel.");
        }
        $opens = match ($this->kind) {
            'resource' => $target->viewableBy($user) && (! isset($this->opens['create']) || $target->creatable($user)),
            'page' => $kabinet->opens($target, $user),
            'url' => true,
        };

        return $opens ? ['entry' => $entry + [$this->kind => $this->target] + $this->opens, 'sort' => $this->sort ?? 0] : null;
    }
}
