<?php

namespace Kabinet\Ports;

use Kabinet\Action;
use Kabinet\Resource;

/**
 * Queued actions: each start keeps a run the client polls and hands the work to the framework's
 * queue, where it runs as `Action::attempt` (bulk) or `Action::work` (standalone). Returns the run's id.
 */
interface Queue
{
    /** @param  list<string>  $ids */
    public function bulk(Resource $resource, Action $action, object $user, array $ids, array $values): string;

    /** A bulk action over every record list query `query` matches when the worker gets to it. */
    public function matching(Resource $resource, Action $action, object $user, string $query, array $values): string;

    /** `record`: the id of the record a form action (`Action::form`) runs for, which the worker finds again (`Action::formRecord`). */
    public function standalone(Resource $resource, Action $action, object $user, string $query, array $values, ?string $record = null): string;
}
