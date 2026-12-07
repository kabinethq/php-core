<?php

namespace Kabinet;

/** A queued run as a standalone action's handler gets it in the worker (`Action::queued`). */
interface Run
{
    /** Its id: the protocol's `run`. */
    public function key(): string;

    /** Offers the file at `path` on the panel's disk, such as an export's, for download once the run completes. */
    public function keepFile(string $path): void;
}
