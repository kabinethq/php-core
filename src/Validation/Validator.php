<?php

namespace Kabinet\Validation;

use Kabinet\Backend;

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
            $failed = self::first($checks, $data, $key, $nullable[$key] ?? false);
            if ($failed !== null) {
                [$message, $params] = $failed;
                $errors[$key] = [Backend::translator()->translate($message, ['attribute' => $labels[$key] ?? $key] + $params)];
            }
        }

        return $errors;
    }

    /**
     * @param  list<Rule>  $checks
     * @return ?array{string, array<string, string|int|float>} the first failure's message and its rule's params
     */
    private static function first(array $checks, array $data, string $key, bool $nullable): ?array
    {
        $value = $data[$key] ?? null;
        $skipped = ! array_key_exists($key, $data) || (is_string($value) && trim($value) === '') || ($nullable && $value === null);
        foreach ($checks as $rule) {
            $message = $skipped && ! $rule->implicit ? null : ($rule->check)($value);
            if ($message !== null) {
                return [$message, $rule->params];
            }
        }

        return null;
    }
}
