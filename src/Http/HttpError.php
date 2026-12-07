<?php

namespace Kabinet\Http;

use RuntimeException;

/** An HTTP error the client gets as `{ message }`: the message when given, the status text otherwise. */
final class HttpError extends RuntimeException
{
    public function __construct(public readonly int $status, string $message = '')
    {
        parent::__construct($message);
    }
}
