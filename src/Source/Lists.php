<?php

namespace Kabinet\Source;

use Kabinet\Table\ListQuery;

/**
 * A source that lists: the resource's table. Every source does. Rows are models or DTOs; without
 * `Finds` they have no key, so the table only shows them (`keyed: false`): no selection, no opening.
 */
interface Lists
{
    /**
     * The rows `user` sees for `query`: searched, filtered and sorted as it says, one page of
     * `perPage` rows from `page`, or every row when `perPage` is null (`Table::paginated(false)`).
     */
    public function list(ListQuery $query, object $user): Page;
}
