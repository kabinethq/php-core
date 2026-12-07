<?php

namespace Kabinet\Http;

/** A file in a multipart request, as the framework received it. */
final readonly class UploadedFile
{
    /**
     * @param  string  $name  what the client called it
     * @param  string  $path  where the request's copy is, until the request ends; empty when it didn't arrive
     */
    public function __construct(
        public string $name,
        public string $path,
        public int $size,
        public bool $valid,
    ) {}

    /** The name's extension as sent, without the dot. */
    public function extension(): string
    {
        return pathinfo($this->name, PATHINFO_EXTENSION);
    }
}
