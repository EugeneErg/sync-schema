<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** Another record, or null. */
final readonly class OneField extends Field
{
    /** @param string $type the name of its type */
    public function __construct(public string $type, bool $isHidden = false, ?string $description = null, bool $isDeprecated = false)
    {
        parent::__construct($isHidden, $description, $isDeprecated);
    }
}
