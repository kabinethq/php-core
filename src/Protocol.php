<?php

namespace Kabinet;

use LogicException;
use ReflectionClass;

/**
 * The protocol version the server speaks, and what each minor version added. The client names its
 * version in `X-Kabinet-Protocol: <major>.<minor>`. A minor only adds, so any minor of our major is
 * served, with what a newer minor added turned into what the client knows; another major is a 426.
 */
final class Protocol
{
    public const VERSION = '1.0';

    public const HEADER = 'X-Kabinet-Protocol';

    /** The 426's message, with `protocol` our version. */
    public const UNSUPPORTED = 'Unsupported protocol version.';

    /**
     * Components by the minor they came in, and what a client of an older minor gets instead. Empty in 1.0,
     * the first version anyone sees; a static, not a constant, only so a test can give it an entry.
     *
     * @var array<string, array{minor: int, instead: string}>
     */
    private static array $added = [];

    /**
     * The current request's client minor (`serve`).
     *
     * ponytail: per process, set as each request starts; pass it down to `schema()` if one process
     * ever serves requests concurrently.
     */
    private static ?int $client = null;

    /**
     * Serves the request whose `X-Kabinet-Protocol` is `header` (empty without one): false for a client
     * we can't serve, which gets the 426 before anything else is checked or written.
     */
    public static function serve(string $header): bool
    {
        self::$client = self::clientMinor($header);

        return self::$client !== null;
    }

    /** `component` as the current request's client knows it. */
    public static function component(string $component): string
    {
        $added = self::$added[$component] ?? null;
        if ($added === null) {
            return $component;
        }

        return (self::$client ?? self::minor(self::VERSION)) < $added['minor'] ? $added['instead'] : $component;
    }

    /**
     * What the protocol calls `component`: the short name of its core class. A subclass, such as a plugin's
     * `Permissions` on `CheckboxList`, is still the component it extends. One of a base class (`Field`,
     * `Column`…) is none the client knows: it fails here, as the schema is built.
     */
    public static function name(object $component): string
    {
        $class = $component::class;
        while (preg_match('~^Kabinet\\\\(Form|Table|Infolist|Metric)\\\\\w+$~', $class) !== 1 && ($parent = get_parent_class($class)) !== false) {
            $class = $parent;
        }
        $name = basename(str_replace('\\', '/', $class));
        if ((new ReflectionClass($class))->isAbstract()) {
            throw new LogicException($component::class." extends {$name}, which the protocol has no component for: extend a built-in one (a field, column or entry may also name its own with `component()`).");
        }

        return $name;
    }

    /**
     * The client's minor version; ours without the header (curl, scripts, server-to-server), and null
     * for another major or not a version at all.
     */
    private static function clientMinor(string $header): ?int
    {
        if ($header === '') {
            return self::minor(self::VERSION);
        }
        if (! preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)$/D', $header) || strtok($header, '.') !== strtok(self::VERSION, '.')) {
            return null;
        }

        return self::minor($header);
    }

    private static function minor(string $version): int
    {
        return (int) explode('.', $version)[1];
    }
}
