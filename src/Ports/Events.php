<?php

namespace Kabinet\Ports;

use Closure;
use Kabinet\RecordChanged;
use Throwable;

/** What the panel tells the app: record changes, and failures it handled without failing the request. */
interface Events
{
    /** @param  Closure(RecordChanged): void  $listener */
    public function listen(Closure $listener): void;

    /** Calls the listeners now, inside the change's transaction. */
    public function dispatch(RecordChanged $change): void;

    public function report(Throwable $failure): void;
}
