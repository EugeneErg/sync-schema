<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** The argument is the key of the record that the command creates. */
final readonly class NewKey
{
    /**
     * @param string $type         the name of its type
     * @param bool   $isFromClient the client makes the real key; otherwise a temporary one
     */
    public function __construct(public string $type, public bool $isFromClient = false) {}
}
