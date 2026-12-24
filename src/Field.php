<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** A field of a record: {@see ValueField}, {@see OneField} or {@see ManyField}. That tells how it is selected. */
abstract readonly class Field
{
    /** @param bool $isHidden some users do not see it */
    public function __construct(
        public bool $isHidden,
        public ?string $description,
        public bool $isDeprecated,
    ) {}
}
