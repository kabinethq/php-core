<?php

namespace Kabinet\Ports;

/**
 * The language the panel speaks to this request's user, through the framework's translations. The core's own text
 * is English and is its own key (`The :attribute field is required.`); `:name` placeholders take `params`.
 */
interface Translator
{
    /** A BCP 47 tag, such as `uk` or `en-US`: the bootstrap's `locale`. */
    public function locale(): string;

    /** @param  array<string, string|int|float>  $params  by name, without the colon */
    public function translate(string $text, array $params = []): string;
}
