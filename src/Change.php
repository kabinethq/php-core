<?php

namespace Kabinet;

/** What happened to a record (`RecordChanged`). */
enum Change: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';
    case Action = 'action';
}
