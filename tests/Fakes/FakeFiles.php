<?php

namespace Kabinet\Tests\Fakes;

use BadMethodCallException;
use DateTimeInterface;
use Kabinet\Http\UploadedFile;
use Kabinet\Ports\Files;

/** A disk in memory: the uploads waiting for a save, and what was written. */
final class FakeFiles implements Files
{
    /** @var array<string, string> paths of the uploads `available` vouches for, by id, whoever asks for whatever intent */
    public array $uploads = [];

    /** @var list<array{string, string}> what `upload` kept: its name and intent */
    public array $uploaded = [];

    /** @var array<string, string> contents by path, as `put` left them */
    public array $written = [];

    /** The disk this one stands for; null: the panel's. */
    public ?string $disk = null;

    public function on(?string $disk): self
    {
        $on = clone $this;
        $on->disk = $disk;

        return $on;
    }

    public function available(string $id, object $user, string $intent): ?string
    {
        return $this->uploads[$id] ?? null;
    }

    public function put(string $path, string $contents): void
    {
        $this->written[$path] = $contents;
    }

    public function upload(UploadedFile $file, string $name, object $user, string $intent): string
    {
        $this->uploaded[] = [$name, $intent];

        return 'u'.count($this->uploaded);
    }

    public function take(string $id, ?string $directory = null): string
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function prune(DateTimeInterface $before): int
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function url(string $path): string
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function exists(string $path): bool
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function head(string $path, int $bytes): string
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function files(string $directory): array
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function directories(string $directory): array
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function delete(array $paths): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function writeStream(string $path, mixed $stream): void
    {
        throw new BadMethodCallException(__METHOD__);
    }

    public function readStream(string $path): mixed
    {
        throw new BadMethodCallException(__METHOD__);
    }
}
