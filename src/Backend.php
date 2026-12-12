<?php

namespace Kabinet;

use Closure;
use Kabinet\Ports\Access;
use Kabinet\Ports\Events;
use Kabinet\Ports\Files;
use Kabinet\Ports\Notifications;
use Kabinet\Ports\Queries;
use Kabinet\Ports\Queue;
use Kabinet\Ports\Records;
use Kabinet\Ports\Relations;
use Kabinet\Ports\Translator;
use LogicException;

/**
 * The framework behind the core: its adapter sets the ports once, at boot (`use`).
 *
 * An app reads the ports (`records()`, `queries()`, `access()`…) where it has no framework service at hand; the
 * setters are the adapter's (`@internal`): an app configures them through its framework (`config/kabinet.php`).
 *
 * ponytail: one backend per process, held statically, as declarations (`TextInput::make`) are built
 * with no panel at hand; pass it down from `Kabinet` if two frameworks ever share a process.
 */
final class Backend
{
    private static ?self $current = null;

    /** Where the app mounts the API (`mount`). */
    private static string $prefix = '/kabinet';

    /** @var array{default: string, switcher?: true, name?: string, picker?: true} the bootstrap's `theme` (`theme`) */
    private static array $theme = ['default' => 'system'];

    /** The framework's translations (`translateWith`); English as written until an adapter sets them. */
    private static ?Translator $translator = null;

    /** The bootstrap's `buttons` (`buttons`): how the panel's buttons show; null, the frontend's default (both). */
    private static ?string $buttons = null;

    /** The bootstrap's `headings`; null, the theme's default (else `plain`). */
    private static ?string $headings = null;

    /** Every table's look unless it says its own: `tables()`, checked. */
    private static array $tables = self::TABLES;

    private const TABLES = [
        'per_page' => 10,
        'per_page_options' => [10, 25, 50, 100],
        // The look: null leaves it to the theme, else the frontend (normal, not sticky, filters in the bar, with
        // label, count and chips).
        'density' => null,
        'sticky' => ['header' => null, 'column' => null],
        'filters' => ['menu' => null, 'label' => null, 'count' => null, 'chips' => null],
        'actions' => ['column' => ['view', 'edit', 'delete'], 'menu' => false],
    ];

    /** The bootstrap's `timezone` (`timezone`): moments shown in it, unless a field names its own. */
    private static ?string $timezone = null;

    /** @var array{name?: string, logo?: string} */
    private static array $brand = [];

    /** @var array<string, array> */
    private static array $pluginOptions = [];

    /** The app's secret (`sign`): what makes a `signature` unguessable. */
    private static string $key = '';

    private function __construct(
        private readonly Records $records,
        private readonly Queries $queries,
        private readonly Relations $relations,
        private readonly Access $access,
        private readonly Files $files,
        private readonly Queue $queue,
        private readonly Events $events,
        private readonly Notifications $notifications,
    ) {}

    /**
     * Sets the ports: a boot starts over, so wrappers of an earlier one (`wrapAccess`) are gone. An app
     * booted again, as each test of a framework's suite is, builds its panel and wraps again.
     *
     * @internal the adapter's, at boot
     */
    public static function use(Records $records, Queries $queries, Relations $relations, Access $access, Files $files, Queue $queue, Events $events, Notifications $notifications): void
    {
        self::$current = new self($records, $queries, $relations, $access, $files, $queue, $events, $notifications);
    }

    /**
     * Puts `wrap(access)` in the access port's place, such as a permissions plugin layered over the
     * framework's policies. Call it after `use`.
     *
     * @param  Closure(Access): Access  $wrap
     *
     * @internal the adapter's, at boot
     */
    public static function wrapAccess(Closure $wrap): void
    {
        $now = self::current();
        self::$current = new self($now->records, $now->queries, $now->relations, $wrap($now->access), $now->files, $now->queue, $now->events, $now->notifications);
    }

    /**
     * The path the app serves the API under, such as `/kabinet` (the default) or `/admin/api`.
     *
     * @internal the adapter's, at boot
     */
    public static function mount(string $prefix): void
    {
        self::$prefix = '/'.trim($prefix, '/');
    }

    public static function prefix(): string
    {
        return self::$prefix;
    }

    /**
     * The look the panel opens in, `system` (the device's), `light` or `dark`, and whether users may
     * switch it; the visual theme it opens in (`name`, a frontend theme plugin's, such as `slate`; `null`:
     * the panel's default) and whether users may pick another. Without a call: the device's look and the
     * default theme, nothing to switch.
     *
     * @internal the adapter's, at boot
     */
    public static function theme(string $default, bool $switcher = false, ?string $name = null, bool $picker = false): void
    {
        if (! in_array($default, ['system', 'light', 'dark'], true)) {
            throw new LogicException("Theme `{$default}`: expected `system`, `light` or `dark`.");
        }
        if ($name === '') {
            throw new LogicException('Theme name: expected a name or `null` (the default theme), not an empty string.');
        }
        // The protocol writes flags only as `true`: an off switcher or picker is absent.
        self::$theme = ['default' => $default]
            + ($switcher ? ['switcher' => true] : [])
            + ($name !== null ? ['name' => $name] : [])
            + ($picker ? ['picker' => true] : []);
    }

    /** @return array{default: string, switcher?: true, name?: string, picker?: true} */
    public static function themeSettings(): array
    {
        return self::$theme;
    }

    /**
     * How the panel's buttons show, its own (New, Edit, Save…) and the actions that don't say: `icon`, `label` or
     * `both`; null, the default, is both. A button without an icon shows its label.
     *
     * @internal the adapter's, at boot
     */
    public static function buttons(?string $show): void
    {
        self::$buttons = $show === null ? null : self::buttonShow($show, 'Buttons');
    }

    /**
     * Every table's look unless it says its own (`Table::perPage()`, `density()`, `sticky()`, `filtersDropdown()`,
     * `filterDisplay()`, `actionsColumn()`): `per_page`, `per_page_options`, `density` (`normal`, `compact`),
     * `sticky` (`header`, `column`), `filters` (`menu`: behind a Filters button; `label`, `count`: what that button
     * shows; `chips`: the active filters under the toolbar) and `actions` (`column`: rows open by View / Edit / Delete,
     * `true`, the default, or a list of them; `false`: by a click on the row; `menu`: those in the row's menu).
     * What's left out keeps its default.
     *
     * @internal the adapter's, at boot
     */
    public static function tables(array $settings): void
    {
        $tables = array_replace_recursive(self::TABLES, $settings);
        // Lists replace, not merge by index.
        $tables['per_page_options'] = $settings['per_page_options'] ?? self::TABLES['per_page_options'];
        $tables['actions']['column'] = self::actionButtons($settings['actions']['column'] ?? self::TABLES['actions']['column']);
        self::pageSizes($tables['per_page'], $tables['per_page_options'], 'Tables');
        in_array($tables['density'], [null, 'normal', 'compact'], true)
            || throw new LogicException("Tables' density `{$tables['density']}`: expected `normal` or `compact`.");
        self::$tables = $tables;
    }

    public static function tablesSetting(): array
    {
        return self::$tables;
    }

    /** @internal A page size and the sizes offered, checked: 1..100, distinct, the size among them. */
    public static function pageSizes(int $perPage, array $sizes, string $where): void
    {
        $valid = $sizes !== [] && array_is_list($sizes) && count(array_unique($sizes)) === count($sizes)
            && array_filter($sizes, fn ($size) => is_int($size) && $size >= 1 && $size <= 100) === $sizes;
        $valid || throw new LogicException("{$where}: `per_page_options` are distinct page sizes 1..100.");
        in_array($perPage, $sizes, true) || throw new LogicException("{$where}: `per_page_options` lack `per_page` {$perPage}.");
    }

    /** @internal An actions column's buttons, checked: `true` is all of them. */
    public static function actionButtons(bool|array $buttons): array|false
    {
        if (is_bool($buttons)) {
            return $buttons ? ['view', 'edit', 'delete'] : false;
        }
        $unknown = array_diff($buttons, ['view', 'edit', 'delete']);
        if ($unknown) {
            throw new \InvalidArgumentException('An actions column shows view, edit or delete, not "'.implode('", "', $unknown).'".');
        }

        return array_values(array_unique($buttons));
    }

    /**
     * How cards show their heading: `plain`, a title over the card's toolbar, or `bar`, a strip across its top
     * with the card's actions at its right.
     *
     * @internal the adapter's, at boot
     */
    public static function headings(?string $style): void
    {
        if (! in_array($style, [null, 'plain', 'bar'], true)) {
            throw new LogicException("Headings `{$style}`: expected `plain` or `bar`.");
        }
        self::$headings = $style;
    }

    public static function headingsSetting(): ?string
    {
        return self::$headings;
    }

    public static function buttonsSetting(): ?string
    {
        return self::$buttons;
    }

    /** @internal `$show` checked: `icon`, `label` or `both`; `$what` names the setting in the error. */
    public static function buttonShow(string $show, string $what): string
    {
        if (! in_array($show, ['icon', 'label', 'both'], true)) {
            throw new LogicException("{$what} `{$show}`: expected `icon`, `label` or `both`.");
        }

        return $show;
    }

    /**
     * What the panel's header shows: its `name` (null: the page's title, the app's name) and a `logo`'s URL
     * (null: the name as text). Without a call: the app's name.
     *
     * @internal the adapter's, at boot
     */
    public static function brand(?string $name, ?string $logo = null): void
    {
        self::$brand = array_filter(['name' => $name, 'logo' => $logo], fn (?string $value) => $value !== null && $value !== '');
    }

    /** @return array{name?: string, logo?: string} */
    public static function brandSetting(): array
    {
        return self::$brand;
    }

    /**
     * Frontend plugins' options by package name, such as `['@kabinethq/tabs' => ['new' => 'start']]`: what each
     * means is the plugin's own business. A prebuilt plugin has no other way to be configured.
     *
     * @internal the adapter's, at boot
     *
     * @param  array<string, array>  $options
     */
    public static function pluginOptions(array $options): void
    {
        self::$pluginOptions = $options;
    }

    /** @return array<string, object> as JSON objects, an empty one too */
    public static function pluginOptionsSetting(): array
    {
        return array_map(fn (array $options) => (object) $options, self::$pluginOptions);
    }

    /**
     * The zone the panel shows and takes moments in, for every user (`Europe/Kyiv`); a field's own
     * `timezone()` wins. `null`, the default: each user's own zone.
     *
     * @internal the adapter's, at boot
     */
    public static function timezone(?string $zone): void
    {
        self::$timezone = $zone === null ? null : Dates::zone($zone);
    }

    public static function timezoneSetting(): ?string
    {
        return self::$timezone;
    }

    /**
     * The framework's translations of the core's text, and the language of the request (the bootstrap's `locale`).
     *
     * @internal the adapter's, at boot
     */
    public static function translateWith(Translator $translator): void
    {
        self::$translator = $translator;
    }

    public static function translator(): Translator
    {
        return self::$translator ??= new English;
    }

    /**
     * The app's secret key (Laravel's `APP_KEY`, Symfony's `kernel.secret`), which `signature` keys its hashes with.
     *
     * @internal the adapter's, at boot
     */
    public static function sign(string $key): void
    {
        self::$key = $key;
    }

    /** A keyed hash of `data`: one a client can't recompute, so it can't test guesses of what went in. */
    public static function signature(string $data): string
    {
        self::$key !== '' || throw new LogicException('No secret key: the adapter calls `Backend::sign()` with the app\'s.');

        return hash_hmac('sha256', $data, self::$key);
    }

    /** `path` of the API (`/downloads/1`) as the client requests it: under the app's prefix. */
    public static function url(string $path): string
    {
        return self::$prefix.$path;
    }

    public static function records(): Records
    {
        return self::current()->records;
    }

    public static function queries(): Queries
    {
        return self::current()->queries;
    }

    public static function relations(): Relations
    {
        return self::current()->relations;
    }

    public static function access(): Access
    {
        return self::current()->access;
    }

    public static function files(): Files
    {
        return self::current()->files;
    }

    public static function queue(): Queue
    {
        return self::current()->queue;
    }

    public static function events(): Events
    {
        return self::current()->events;
    }

    public static function notifications(): Notifications
    {
        return self::current()->notifications;
    }

    private static function current(): self
    {
        return self::$current ?? throw new LogicException('No kabinet backend: an adapter sets it at boot.');
    }
}
