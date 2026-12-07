<?php

namespace Kabinet\Validation;

/**
 * Runs fields' rules over input, in order, up to a field's first failure: one message per field.
 * Only `required` checks an absent or blank value; a nullable field's null passes the rest.
 */
final class Validator
{
    /**
     * @param  array<string, list<Rule>>  $rules  by key
     * @param  array<string, string>  $labels  what `:attribute` reads, by key
     * @param  array<string, bool>  $nullable  keys whose null passes
     * @return array<string, list<string>> the failures' messages, in the rules' order
     */
    public static function errors(array $data, array $rules, array $labels, array $nullable = []): array
    {
        $errors = [];
        foreach ($rules as $key => $checks) {
            $message = self::first($checks, $data, $key, $nullable[$key] ?? false);
            if ($message !== null) {
                $errors[$key] = [str_replace(':attribute', $labels[$key] ?? $key, $message)];
            }
        }

        return $errors;
    }

    /** @param  list<Rule>  $checks */
    private static function first(array $checks, array $data, string $key, bool $nullable): ?string
    {
        $value = $data[$key] ?? null;
        $skipped = ! array_key_exists($key, $data) || (is_string($value) && trim($value) === '') || ($nullable && $value === null);
        foreach ($checks as $rule) {
            $message = $skipped && ! $rule->implicit ? null : ($rule->check)($value);
            if ($message !== null) {
                return $message;
            }
        }

        return null;
    }
}
