<?php

namespace Kabinet\Http;

/** What a handler answers: JSON, nothing, or a file of a disk. The adapter writes it out. */
final readonly class Response
{
    private function __construct(
        public int $status,
        public mixed $data = null,
        public array $headers = [],
        /** A path on the panel's disk. */
        public ?string $file = null,
        /** The file as an attachment named as the file, its type told by its extension. */
        public bool $download = false,
        /** The disk `file` is on; null: the panel's. */
        public ?string $disk = null,
    ) {}

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self($status, $data, $headers);
    }

    public static function empty(): self
    {
        return new self(204);
    }

    /** The file at `path` on `disk` (null: the panel's), with exactly these headers (its type and disposition among them). */
    public static function file(string $path, array $headers, ?string $disk = null): self
    {
        return new self(200, headers: $headers, file: $path, disk: $disk);
    }

    public static function download(string $path): self
    {
        return new self(200, file: $path, download: true);
    }

    /**
     * A `Content-Disposition` value (`attachment` or `inline`) for a file named `name`. Old clients
     * read the quoted `filename`, so it is plain ASCII without quotes or backslashes; any other name
     * also goes whole as RFC 6266's `filename*`.
     */
    public static function disposition(string $type, string $name): string
    {
        $fallback = preg_replace('/[^\x20-\x7E]+|["\\\\]/', '_', $name);
        $header = "{$type}; filename=\"{$fallback}\"";

        return $fallback === $name ? $header : $header."; filename*=UTF-8''".rawurlencode($name);
    }
}
