<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** What a read gives. */
enum Gives
{
    /** A record, or null. */
    case One;
    case List;
    case Page;
}
