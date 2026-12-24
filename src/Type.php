<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** A kind of records. */
final readonly class Type
{
    /**
     * @param array<string, Field> $fields    by their names
     * @param bool                 $hasLookup whether a record can be found by its key, by "$record"
     */
    public function __construct(
        public Key $key,
        public array $fields = [],
        public ?Version $version = null,
        public bool $hasLookup = true,
        public ?string $description = null,
        public bool $isDeprecated = false,
    ) {}
}
