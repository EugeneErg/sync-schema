<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** A value of the record itself. */
final readonly class ValueField extends Field
{
    public function __construct(public JsonSchema $schema, bool $isHidden = false, ?string $description = null, bool $isDeprecated = false)
    {
        parent::__construct($isHidden, $description, $isDeprecated);
    }
}
