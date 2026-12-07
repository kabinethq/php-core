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

    /** @return list<array> blocks from `Block` */
    abstract public function layout(): array;

    /** Who may open the page: its menu entry and its schema. Everyone by default. */
    public function allows(object $user): bool
    {
        return true;
    }
}
