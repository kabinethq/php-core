<?php

namespace Kabinet;

/** A custom panel page: a tree of blocks (`Block`), filtered per user like the menu and the fields. */
abstract class Page
{
    public const NAME = '';

    public const LABEL = '';

    /** The screen's heading and browser tab, when not the menu's `LABEL`. */
    public const TITLE = null;

    /** The menu groups it sits in, outermost first, by label: `['Inventory', 'Partners']`. Empty: at the top. */
    public const GROUP = [];

    /** Its icon in the menu: a name in the frontend's icon registry, such as Lucide's `package`. */
    public const ICON = null;

    /** Its place in the menu among its siblings: lower first, equal ones in registration order. */
    public const SORT = 0;

    /** The menu's label: `LABEL` unless overridden, as to translate it (a constant can't call `trans()`). */
    public static function label(): string
    {
        return static::LABEL;
    }

    /** @return list<string> the menu groups: `GROUP` unless overridden, as `label()` */
    public static function group(): array
    {
        return static::GROUP;
    }

    /** The screen's heading: `TITLE` unless overridden, as `label()` */
    public static function heading(): ?string
    {
        return static::TITLE;
    }

    /** @return list<array> blocks from `Block` */
    abstract public function layout(): array;

    /**
     * Its actions, in its header: `Action::page(…)`, on no records.
     *
     * @return list<Action>
     */
    public function actions(): array
    {
        return [];
    }

    /** @return list<Action> the actions `user` may run on the page they opened */
    public function actionsFor(object $user): array
    {
        return array_values(array_filter($this->actions(), fn (Action $action) => $action->allows($user)));
    }

    /** Who may open the page: its menu entry and its schema. Everyone by default. */
    public function allows(object $user): bool
    {
        return true;
    }
}
