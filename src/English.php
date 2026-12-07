<?php

namespace Kabinet;

use Kabinet\Ports\Translator;

/** The core's own text as written, until an adapter puts its framework's translations in (`Backend::translateWith`). */
final class English implements Translator
{
    /** The core's translations, a `<locale>.json` each, keyed by the English text: adapters hand them to their framework. */
    public const TRANSLATIONS = __DIR__.'/../lang';

    public function locale(): string
    {
        return 'en';
    }

    public function translate(string $text, array $params = []): string
    {
        return self::fill($text, $params);
    }

    /** `:name` replaced by `params['name']`, longest names first, so `:max` never eats `:maximum`. */
    public static function fill(string $text, array $params): string
    {
        uksort($params, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        return strtr($text, array_combine(array_map(fn (string $name) => ":{$name}", array_keys($params)), array_map('strval', $params)) ?: []);
    }
}
