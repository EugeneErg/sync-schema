<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** The key of a record. Over the network it is a string, whatever it is for the project. */
final readonly class Key
{
    public function __construct(public string $name, public KeyType $type) {}
}
