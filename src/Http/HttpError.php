<?php

namespace Kabinet\Http;

use RuntimeException;

/**
 * An HTTP error the client gets as `{ message }`: the message when given, the status text otherwise. `code`: a
 * reason the client acts on, whatever language the message is in (`stale`: the record changed since it was read).
 */
final class HttpError extends RuntimeException
{
    public const STALE = 'stale';

    public function __construct(public readonly int $status, string $message = '', public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }
}
