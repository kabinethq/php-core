<?php

namespace Kabinet\Ports;

use Kabinet\Http\UploadedFile;

/**
 * The panel's disk: record files, uploads waiting for a save, downloads, files actions write. Paths are the disk's.
 * A file field may keep its files on another disk (`on`); uploads always wait on the panel's.
 */
interface Files
{
    /** The files of disk `disk` (null: the panel's), with the same uploads. */
    public function on(?string $disk): self;

    /**
     * Keeps `file` as `name` for `user` and `intent` (what it is for: a field of a record, of a new one, of an
     * action's form; the core's opaque string), until a save takes it or it is pruned. Returns its id.
     */
    public function upload(UploadedFile $file, string $name, object $user, string $intent): string;

    /** The path of `id` if it is an untaken upload of `user` for `intent`, or null; locked until the transaction ends. */
    public function available(string $id, object $user, string $intent): ?string;

    /**
     * Takes an upload `available` vouched for, onto this disk, and returns its file's path there, now the caller's
     * to keep: `<directory>/<id>/<its name>`, or where the backend kept the upload when `directory` is null.
     */
    public function take(string $id, ?string $directory = null): string;

    /** Deletes the uploads no save took before `before`, files and all, and downloads made before it; returns how many uploads. */
    public function prune(\DateTimeInterface $before): int;

    public function exists(string $path): bool;

    /** Where anyone reaches the file on a disk that serves its files (Laravel: `Storage::url`). */
    public function url(string $path): string;

    /** The file's first `bytes` bytes. */
    public function head(string $path, int $bytes): string;

    public function put(string $path, string $contents): void;

    /** @return list<string> the files in `directory` */
    public function files(string $directory): array;

    /** @return list<string> the directories in `directory` */
    public function directories(string $directory): array;

    /** @param  list<string>  $paths */
    public function delete(array $paths): void;

    /** Writes `stream` (open for reading) to `path`, creating its directories. */
    public function writeStream(string $path, mixed $stream): void;

    /** @return resource the file, open for reading; the caller closes it */
    public function readStream(string $path): mixed;
}
