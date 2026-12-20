<?php

namespace Kabinet;

use JsonSerializable;

/**
 * The outcome of a bulk action, or of a queued standalone one such as an import. Records (or rows)
 * that fail don't stop the others.
 */
final class BulkResult implements JsonSerializable
{
    public int $succeeded = 0;

    public int $failed = 0;

    /** @var list<array> a bulk action's `{id, reason}`, an import's `{row, errors}` */
    public array $failures = [];

    /** @var array<string, mixed>|null a form action's values for the form (`Action::form`) */
    public ?array $values = null;

    public function __construct(public readonly int $total) {}

    /** As `jsonSerialize` wrote it. */
    public static function from(array $stored): self
    {
        $result = new self($stored['total']);
        $result->succeeded = $stored['succeeded'];
        $result->failed = $stored['failed'];
        $result->failures = $stored['failures'];
        $result->values = $stored['values'] ?? null;

        return $result;
    }

    /** Counts one record: `reason` is why it failed (`not_found`, `forbidden`, …), null when it succeeded. */
    public function add(string $id, ?string $reason): void
    {
        $reason === null ? $this->succeed() : $this->fail(['id' => $id, 'reason' => $reason]);
    }

    public function succeed(): void
    {
        $this->succeeded++;
    }

    /** `failure` says which one failed and why. */
    public function fail(array $failure): void
    {
        $this->failed++;
        $this->failures[] = $failure;
    }

    public function jsonSerialize(): array
    {
        $json = ['total' => $this->total, 'succeeded' => $this->succeeded, 'failed' => $this->failed, 'failures' => $this->failures];

        return $this->values === null ? $json : [...$json, 'values' => (object) $this->values];
    }
}
