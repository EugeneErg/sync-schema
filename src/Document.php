<?php

declare(strict_types=1);

namespace EugeneErg\SyncSchema;

/** All that a server has, as the front may know it: https://eugeneerg.github.io/docs/standards/sync/schema */
final readonly class Document
{
    /**
     * @param array<string, Type>       $types       by their names, as the rest
     * @param array<string, Read>       $reads
     * @param array<string, Command>    $commands
     * @param array<string, JsonSchema> $definitions the values met more than once: "$ref": "#/$defs/Money"
     * @param int                       $protocol    the version of the protocol the server speaks
     */
    public function __construct(
        public array $types = [],
        public array $reads = [],
        public array $commands = [],
        public array $definitions = [],
        public Limits $limits = new Limits(),
        public int $protocol = 1,
    ) {}
}
