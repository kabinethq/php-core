<?php

namespace Kabinet\Http;

/**
 * A panel request as the adapter hands it over: the signed-in user, the query string and the body,
 * both already cleaned as the framework does (text trimmed, blank text null). Route parameters go to
 * the handler as arguments.
 */
final readonly class Request
{
    /**
     * @param  array  $input  the JSON body's fields, or a multipart body's with its files (`UploadedFile`)
     * @param  string  $content  the raw body, to tell bad JSON (400) and a non-object (422) apart
     * @param  array<string, UploadedFile>  $files
     */
    public function __construct(
        public object $user,
        public array $query = [],
        public array $input = [],
        public string $content = '',
        public bool $multipart = false,
        public array $files = [],
    ) {}
}
