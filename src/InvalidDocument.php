<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

use RuntimeException;

/** It is not the schema of a server. All that is wrong is told at once. */
final class InvalidDocument extends RuntimeException
{
    /** @param non-empty-list<Problem> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode("\n", array_map(static fn(Problem $problem): string => $problem->text(), $problems)));
    }
}
