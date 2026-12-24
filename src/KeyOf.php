<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** The argument is the key of a record that is there. */
final readonly class KeyOf
{
    /**
     * @param string $type        the name of its type
     * @param bool   $isReference the record is only mentioned, and not changed
     */
    public function __construct(public string $type, public bool $isReference = false) {}
}
