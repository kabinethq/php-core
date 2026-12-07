<?php

namespace Kabinet\Form;

use LogicException;

/**
 * The protocol's limited expression (`visible_when`), as JSON arrays: `{ "field": "status" }`,
 * `{ "value": … }`, or `{ "op": "eq" | "in" | "filled" | "not" | "and" | "or", "args": [ … ] }`.
 * The client evaluates the same tree; the server repeats it on save, so the two must agree exactly.
 */
final class Expr
{
    /** @param  array<string, mixed>  $values  the form's values by field key */
    public static function evaluate(array $expr, array $values): mixed
    {
        if (array_key_exists('field', $expr)) {
            return $values[$expr['field']] ?? null;
        }
        if (array_key_exists('value', $expr)) {
            return $expr['value'];
        }
        $args = array_map(fn (array $arg) => self::evaluate($arg, $values), $expr['args']);

        return match ($expr['op']) {
            'eq' => $args[0] === $args[1],
            'in' => is_array($args[1]) && in_array($args[0], $args[1], true),
            'filled' => $args[0] !== null && $args[0] !== '',
            'not' => $args[0] !== true,
            'and' => ! in_array(false, array_map(fn ($arg) => $arg === true, $args), true),
            'or' => in_array(true, $args, true),
        };
    }

    /**
     * The fields `expr` reads. Also checks its shape, so a malformed tree fails the boot, not a save.
     *
     * @return list<string>
     */
    public static function fields(array $expr): array
    {
        if (array_key_exists('field', $expr)) {
            return [$expr['field']];
        }
        if (array_key_exists('value', $expr)) {
            return [];
        }
        $arity = match ($expr['op'] ?? null) {
            'eq', 'in' => 2,
            'filled', 'not' => 1,
            'and', 'or' => null,
            default => throw new LogicException('Unknown expression '.json_encode($expr).'.'),
        };
        $args = $expr['args'] ?? null;
        if (! is_array($args) || ($arity !== null && count($args) !== $arity)) {
            throw new LogicException("`{$expr['op']}` takes ".($arity ?? 'a list of').' arguments in '.json_encode($expr).'.');
        }

        return array_merge([], ...array_map(self::fields(...), $args));
    }
}
