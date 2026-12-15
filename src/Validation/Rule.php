<?php

namespace Kabinet\Validation;

use Closure;
use Kabinet\Http\UploadedFile;

/**
 * One check of a field's value. Messages say `:attribute` for the field's label and `:name` for `params`; their
 * English wording is the protocol's, which the conformance suite holds every backend to, and the key the framework
 * translates them by (`Backend::translator`).
 */
final class Rule
{
    /**
     * @param  Closure(mixed): ?string  $check  the failure's message, or null when the value passes
     * @param  array<string, string|int|float>  $params  what the message's `:name`s read
     */
    private function __construct(public readonly Closure $check, public readonly bool $implicit = false, public readonly array $params = []) {}

    /**
     * A rule of the field's own, such as a lookup: `fn ($value) => $ok ? null : 'The selected :attribute is invalid.'`.
     *
     * @param  array<string, string|int|float>  $params
     */
    public static function of(Closure $check, array $params = []): self
    {
        return new self($check, params: $params);
    }

    /** Present and not blank: not null, not whitespace, not an empty list, not a file that didn't arrive. Runs on an absent value too. */
    public static function required(): self
    {
        return new self(fn (mixed $value) => self::filled($value) ? null : 'The :attribute field is required.', implicit: true);
    }

    public static function string(): self
    {
        return new self(fn (mixed $value) => is_string($value) ? null : 'The :attribute field must be a string.');
    }

    /** For text: `string` comes first. */
    public static function maxLength(int $max): self
    {
        return new self(fn (string $value) => mb_strlen($value) <= $max ? null : 'The :attribute field must not be greater than :max characters.', params: ['max' => $max]);
    }

    /** For text: `string` comes first. */
    public static function minLength(int $min): self
    {
        return new self(fn (string $value) => mb_strlen($value) >= $min ? null : 'The :attribute field must be at least :min characters.', params: ['min' => $min]);
    }

    /** A number or a numeric string: a JSON type check comes after the rules. */
    public static function numeric(): self
    {
        return new self(fn (mixed $value) => is_numeric($value) ? null : 'The :attribute field must be a number.');
    }

    /** For numbers: `numeric` comes first. */
    public static function min(int|float $min): self
    {
        return new self(fn (int|float|string $value) => $value + 0 >= $min ? null : 'The :attribute field must be at least :min.', params: ['min' => $min]);
    }

    public static function max(int|float $max): self
    {
        return new self(fn (int|float|string $value) => $value + 0 <= $max ? null : 'The :attribute field must not be greater than :max.', params: ['max' => $max]);
    }

    /**
     * One of `values`, compared as text: `7` passes for `"7"`, and a JSON type check after the rules
     * rejects what shouldn't. Strictly, as text: PHP's loose `==` takes `"1e1"` for `"10"`.
     *
     * @param  list<string>  $values
     */
    public static function in(array $values): self
    {
        return new self(fn (mixed $value) => ! is_array($value) && in_array((string) $value, $values, true) ? null : 'The selected :attribute is invalid.');
    }

    private static function filled(mixed $value): bool
    {
        return match (true) {
            $value === null => false,
            is_string($value) => trim($value) !== '',
            is_array($value) => $value !== [],
            $value instanceof UploadedFile => $value->path !== '',
            default => true,
        };
    }
}
