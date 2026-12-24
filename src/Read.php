<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** Where a request for data may begin. */
final readonly class Read
{
    /**
     * @param string      $type the name of the type of the records
     * @param null|string $key  the argument that is the key of the record given
     */
    public function __construct(
        public string $type,
        public Gives $gives,
        public Arguments $arguments = new Arguments(),
        public ?string $key = null,
        public ?string $description = null,
        public bool $isDeprecated = false,
    ) {}
}
