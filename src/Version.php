<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** The field that changes whenever the record does. It comes with every record, asked for or not. */
final readonly class Version
{
    public function __construct(public string $name, public JsonSchema $schema) {}
}
