<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** What a user may do. */
final readonly class Command
{
    /**
     * @param null|JsonSchema       $result        null when it returns nothing
     * @param bool                  $anyVersion    it suits whatever others did to the record meanwhile
     * @param bool                  $isReplaceable a later one may take its place in the queue
     * @param array<string, string> $rejections    the reasons of its own to refuse, by code, with what each means
     */
    public function __construct(
        public Arguments $arguments = new Arguments(),
        public ?JsonSchema $result = null,
        public bool $anyVersion = false,
        public bool $isReplaceable = false,
        public array $rejections = [],
        public ?string $description = null,
        public bool $isDeprecated = false,
    ) {}
}
