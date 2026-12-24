<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** A list of other records. */
final readonly class ManyField extends Field
{
    /** @param string $type the name of their type */
    public function __construct(
        public string $type,
        public bool $isPaged = false,
        public Arguments $arguments = new Arguments(),
        bool $isHidden = false,
        ?string $description = null,
        bool $isDeprecated = false,
    ) {
        parent::__construct($isHidden, $description, $isDeprecated);
    }
}
