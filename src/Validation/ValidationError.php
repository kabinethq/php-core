<?php

namespace Kabinet\Validation;

use RuntimeException;

/** Invalid input: a 422 whose `errors` are messages by key, the first one its `message`. */
final class ValidationError extends RuntimeException
{
    /** @param  array<string, list<string>>  $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('The given data was invalid.');
    }

    /** @param  array<string, string|list<string>>  $errors  one message or several by key */
    public static function withMessages(array $errors): self
    {
        return new self(array_map(fn (string|array $messages) => (array) $messages, $errors));
    }

    /** @return array<string, list<string>> */
    public function errors(): array
    {
        return $this->errors;
    }
}
