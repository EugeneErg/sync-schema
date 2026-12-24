<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** What a client has to know of the limits of the server. */
final readonly class Limits
{
    /**
     * @param int $page          records in the largest page
     * @param int $commands      commands in one request
     * @param int $retentionDays for how long the server remembers that a command was done
     */
    public function __construct(public int $page = 200, public int $commands = 100, public int $retentionDays = 30) {}
}
